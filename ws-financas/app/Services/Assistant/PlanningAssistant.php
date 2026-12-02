<?php

namespace App\Services\Assistant;

use App\Core\Access\ApprovalPolicy;
use App\Core\Audit\AuditLogger;
use App\Core\Support\BusinessRule;
use App\Core\Support\Money;
use App\Core\Support\Months;
use App\Models\Budget;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Entry;
use App\Models\FinancialGoal;
use App\Models\GoalContribution;
use App\Models\ReportPreference;
use App\Services\CategoryGuesser;
use App\Services\Planning\Planner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * 1.1.12 — consultor financeiro pelo WhatsApp (parte do Assistant):
 * correções e exclusões em linguagem natural (nunca criam lançamento), listas completas com paginação, dívidas de meses
 * anteriores, orçamentos por categoria e geral, "quanto posso gastar", simulações, metas, perguntas ao consultor e
 * preferências. Todos os números vêm do Planner/sistema; nada é ativado ou alterado sem confirmação do cliente.
 */
trait PlanningAssistant
{
    /** Itens por mensagem nas listas (o WhatsApp aceita até 4.096 caracteres; o restante vem com VER MAIS / MOSTRA TUDO). */
    private const PAGE_SIZE = 25;

    private const PLANNING_INTENTS = ['corrigir', 'excluir', 'listar', 'mais', 'dividas', 'orcamento_definir', 'orcamento_remover', 'orcamento_consulta',
        'posso_gastar', 'simular', 'meta_definir', 'meta_aporte', 'meta_consulta', 'consultor', 'preferencia'];

    private function planner(): Planner
    {
        return app(Planner::class);
    }

    /** Intenções de planejamento que precisam de UMA entidade (CPF/CNPJ). */
    private function planning(array $s, array $p, CarbonImmutable $today, ?string $companyId = null): array
    {
        return match ($p['intent']) {
            'corrigir' => $this->editEntry($s, $p, $today),
            'excluir' => $this->deleteEntry($s, $p, $today),
            'listar' => $this->listEntries($s, $p, $today),
            'mais' => $this->more($s, (bool) ($p['all'] ?? false)),
            'dividas' => $this->debtsReply($s, $p, $today),
            'preferencia' => $this->preference($s, $p, $today, $companyId),
            default => $this->withEntity($s, $p, $today, $companyId),
        };
    }

    private function withEntity(array $s, array $p, CarbonImmutable $today, ?string $companyId): array
    {
        $company = $this->entity($s, $p, $companyId);
        if (is_array($company)) {
            return $company;
        }
        $this->lastCompany = $company->name;

        return match ($p['intent']) {
            'orcamento_definir' => $this->budgetSet($s, $p, $company, $today),
            'orcamento_remover' => $this->budgetRemove($s, $p, $company, $today),
            'orcamento_consulta' => $this->budgetShow($p, $company, $today),
            'posso_gastar' => $this->canSpendReply($s, $p, $company, $today),
            'simular' => $this->simulate($s, $company, $today),
            'meta_definir' => $this->goalSet($s, $p, $company, $today),
            'meta_aporte' => $this->goalContribute($s, $p, $company, $today),
            'meta_consulta' => $this->goalShow($company, $today),
            'consultor' => $this->consult($s, $p, $company, $today),
            default => $this->out('Não entendi. '.$this->shortHelp(), 'desconhecido'),
        };
    }

    /** Entidade da pergunta: citada, da conversa, forçada, única ou a padrão do número; senão pergunta (nunca supõe). */
    private function entity(array $s, array $p, ?string $companyId = null): Company|array
    {
        $companies = Company::query()->where('active', true)->orderBy('name')->get();
        $company = $companyId ? $companies->firstWhere('id', $companyId) : null;
        $company ??= ! empty($p['company_hint']) ? $this->matchCompany($companies, $p['company_hint']) : null;
        $company ??= $this->mentionedCompany($companies, (string) ($p['original'] ?? $p['raw'] ?? ''));
        $company ??= ! empty($s['forced_company_id']) ? $companies->firstWhere('id', $s['forced_company_id']) : null;
        $company ??= $companies->count() === 1 ? $companies->first() : null;
        $company ??= $this->planningContextCompany($s, $companies);
        // entidade padrão do número (como nos lançamentos): consultas direto; alterações sempre mostram a entidade e pedem SIM
        $company ??= ! empty($s['default_company_id']) ? $companies->firstWhere('id', $s['default_company_id']) : null;
        if ($company) {
            return $company;
        }
        if ($companies->isEmpty()) {
            return $this->out('Nenhuma entidade disponível para você.', 'bloqueado');
        }

        return $this->ask($s, ['kind' => 'entity', 'options' => $companies->pluck('id')->all()],
            "Para qual entidade?\n".$companies->values()->map(fn ($c, $i) => ($i + 1).' - '.($c->isPerson() ? '👤 ' : '🏢 ').$c->label())->implode("\n")."\n\nResponda com o número.", $p);
    }

    /** Entidade usada nas últimas mensagens (consultoria, planejamento, consultas por entidade), se este número ainda a vê. */
    private function planningContextCompany(array $s, Collection $companies): ?Company
    {
        $last = $this->context($s)['last'] ?? null;
        if (! $last || empty($last['company_hint'])) {
            return null;
        }

        return $companies->firstWhere('name', $last['company_hint']);
    }

    /** Resumo agregado do planejamento para a IA (valores já calculados; sem descrições nem nomes). */
    private function planningFacts(Company $company, CarbonImmutable $today): array
    {
        $pos = $this->planner()->position([$company->id], $today);
        $debts = $this->planner()->debts([$company->id], $today);

        return [
            'mes' => $pos['label'], 'entradas_recebidas' => Money::brl($pos['received']), 'entradas_previstas' => Money::brl($pos['forecast_income']),
            'despesas_pagas' => Money::brl($pos['paid']), 'despesas_a_pagar_no_mes' => Money::brl($pos['pending']), 'atrasadas_de_meses_anteriores' => Money::brl($pos['overdue_prev']),
            'saldo_realizado' => Money::brl($pos['realized_balance']), 'sobra_prevista' => Money::brl($pos['forecast_balance']), 'dias_restantes_no_mes' => $pos['days_left'],
            'contas_atrasadas_total' => Money::brl($debts['overdue_total']), 'contas_atrasadas_quantidade' => $debts['overdue']->count(),
            'limites' => array_map(fn ($b) => ['categoria' => $b['label'], 'limite' => Money::brl($b['limit']), 'gasto' => Money::brl($b['spent']),
                'disponivel' => Money::brl($b['available']), 'percentual' => Planner::pct($b['pct'])], $this->planner()->budgets($company, $today)),
            'metas' => array_map(fn ($g) => ['meta' => $g['kind'], 'valor' => Money::brl($g['target']), 'guardado' => Money::brl($g['saved']), 'falta' => Money::brl($g['remaining'])],
                $this->planner()->goals($company, $today)),
        ];
    }

    // ------------------------------------------------------------------ listas completas com paginação

    /** Guarda o restante da lista e devolve a primeira página. */
    private function paginate(array $s, string $header, array $lines, string $footer, string $intent): array
    {
        $total = count($lines);
        if ($total <= self::PAGE_SIZE) {
            Cache::forget($this->pageKey($s));

            return $this->out($header."\n".implode("\n", $lines).($footer !== '' ? "\n\n".$footer : ''), $intent);
        }
        Cache::put($this->pageKey($s), ['lines' => array_slice($lines, self::PAGE_SIZE), 'shown' => self::PAGE_SIZE, 'total' => $total, 'footer' => $footer, 'intent' => $intent], now()->addMinutes(30));

        return $this->out($header."\n".implode("\n", array_slice($lines, 0, self::PAGE_SIZE))
            ."\n\n📄 Mostrando 1–".self::PAGE_SIZE.' de '.$total.'. Responda *VER MAIS* para os próximos ou *MOSTRA TUDO* para receber o restante.', $intent);
    }

    /** "ver mais", "continua", "mostra o restante" (próxima página) · "mostra tudo" (todo o restante, em várias mensagens). */
    private function more(array $s, bool $all): array
    {
        $page = Cache::get($this->pageKey($s));
        if (! $page || ! $page['lines']) {
            return $this->out('Não há mais itens para mostrar. Peça uma lista, por exemplo: "todas as despesas do mês" ou "todas as receitas do mês".', 'mais');
        }
        $take = $all ? count($page['lines']) : self::PAGE_SIZE;
        $chunk = array_slice($page['lines'], 0, $take);
        $rest = array_slice($page['lines'], $take);
        $from = $page['shown'] + 1;
        $to = $page['shown'] + count($chunk);
        if ($rest) {
            Cache::put($this->pageKey($s), ['lines' => $rest, 'shown' => $to] + $page, now()->addMinutes(30));
            $tail = "\n\n📄 Mostrando ".$from.'–'.$to.' de '.$page['total'].'. Responda *VER MAIS* ou *MOSTRA TUDO*.';
        } else {
            Cache::forget($this->pageKey($s));
            $tail = "\n\n✅ Fim da lista (".$page['total'].' itens).'.($page['footer'] !== '' ? "\n".$page['footer'] : '');
        }

        return $this->out('📄 Itens '.$from.' a '.$to.' de '.$page['total'].":\n".implode("\n", $chunk).$tail, 'mais');
    }

    private function pageKey(array $s): string
    {
        return 'wsf:page:'.$s['key'];
    }

    private function entryLine(Entry $e, bool $multi, bool $withStatus = true): string
    {
        $status = '';
        if ($withStatus && $e->type === 'despesa') {
            $status = $e->paid ? ' ✅' : ($e->due_date->lt(CarbonImmutable::today()) ? ' ⚠️ atrasada' : ' ⏳ a pagar');
        }

        return '• '.$e->due_date->format('d/m').' '.$e->description.' — '.Money::brl($e->amount_cents)
            .' ('.$e->category.($e->payment_method ? ' · '.$e->payment_method : '').($e->costCenter ? ' · '.$e->costCenter->name : '').($multi ? ' · '.$e->company->name : '').')'.$status;
    }

    /** "todas as receitas do mês", "todas as despesas", "contas pagas", "lista das contas a pagar", "despesas no pix"… */
    private function listEntries(array $s, array $p, CarbonImmutable $today): array
    {
        [, $ids, $scope, $multi] = $this->scope($s, $p);
        $per = $p['period'] ?? (new MessageInterpreter)->pastPeriod('', $today);
        $q = Entry::query()->with(['company', 'costCenter'])->whereIn('company_id', $ids);
        $kind = $p['list'] ?? 'despesas';
        $title = match ($kind) {
            'receitas' => '💵 Receitas',
            'pagas' => '✅ Despesas pagas',
            'a_pagar' => '⏳ Contas a pagar',
            'a_receber' => '📥 Valores a receber',
            'atrasadas' => '⚠️ Contas atrasadas',
            'recorrentes' => '🔁 Despesas recorrentes',
            'todos' => '📋 Lançamentos',
            default => '💸 Despesas',
        };
        match ($kind) {
            'receitas' => $q->where('type', 'receita')->whereBetween('due_date', [$per['from'], min($per['to'], $per['to'])]),
            'pagas' => $q->where('type', 'despesa')->where('paid', true)->whereBetween('due_date', [$per['from'], $per['to']]),
            'a_pagar' => $q->where('type', 'despesa')->where('paid', false)->whereBetween('due_date', [$per['from'] ?? $today->toDateString(), $per['to']]),
            'a_receber' => $q->where('type', 'receita')->where('due_date', '>', $today->toDateString())->whereBetween('due_date', [$per['from'] ?? $today->toDateString(), $per['to']]),
            'atrasadas' => $q->where('type', 'despesa')->where('paid', false)->where('due_date', '<', $today->toDateString()),
            'recorrentes' => $q->where('type', 'despesa')->where('recurrence_kind', 'fixa')->whereBetween('due_date', [$per['from'], $per['to']]),
            'todos' => $q->whereBetween('due_date', [$per['from'], $per['to']]),
            default => $q->where('type', 'despesa')->whereBetween('due_date', [$per['from'], $per['to']]),
        };
        $filter = '';
        if (! empty($p['category'])) {
            $q->where('category', $p['category']);
            $filter .= ' · '.$p['category'];
        }
        if (! empty($p['method'])) {
            $q->where('payment_method', $p['method']);
            $filter .= ' · '.$p['method'];
        }
        $rows = $q->orderBy('due_date')->orderBy('created_at')->limit(1000)->get();
        $label = $kind === 'atrasadas' ? 'até hoje' : $per['label'];
        if ($rows->isEmpty()) {
            return $this->out('📭 Nenhum item em "'.trim(preg_replace('/^\S+\s/u', '', $title) ?? $title).'" '.$label.$filter.$scope.'.', 'listar');
        }
        $rec = $rows->where('type', 'receita');
        $exp = $rows->where('type', 'despesa');
        $header = $title.' '.$label.$filter.$scope.":\n"
            .($kind === 'todos'
                ? $rows->count().' lançamentos · receitas '.Money::brl((int) $rec->sum('amount_cents')).' ('.$rec->count().') · despesas '.Money::brl((int) $exp->sum('amount_cents')).' ('.$exp->count().')'
                : $rows->count().' '.($rows->count() === 1 ? 'lançamento' : 'lançamentos').' · total '.Money::brl((int) $rows->sum('amount_cents'))
                    .($kind === 'despesas' ? ' · pago '.Money::brl((int) $exp->where('paid', true)->sum('amount_cents')).' · em aberto '.Money::brl((int) $exp->where('paid', false)->sum('amount_cents')) : ''));
        $lines = $rows->map(fn ($e) => $this->entryLine($e, $multi, $kind !== 'receitas'))->values()->all();

        return $this->paginate($s, $header, $lines, 'Para corrigir um item: "corrija <descrição> para <valor>". Para apagar: "apague <descrição> de <data>".', 'listar');
    }

    // ------------------------------------------------------------------ dívidas e contas atrasadas

    private function debtsReply(array $s, array $p, CarbonImmutable $today): array
    {
        [, $ids, $scope, $multi] = $this->scope($s, $p);
        $d = $this->planner()->debts($ids, $today);
        if ($d['open']->isEmpty()) {
            return $this->out('🎉 Nenhuma conta em aberto'.$scope.'.'.($d['debts_registered'] > 0 ? "\nDívidas cadastradas no painel (financiamentos, cartões): ".Money::brl($d['debts_registered']).'.' : ''), 'dividas');
        }
        $lines = [];
        if ($d['overdue']->isNotEmpty()) {
            $lines[] = '⚠️ *Atrasadas* — '.Money::brl($d['overdue_total']).' ('.$d['overdue']->count().')';
            foreach ($d['overdue']->groupBy('competence')->sortKeys() as $m => $g) {
                $lines[] = '_'.ucfirst(Months::label($m)).'_ — '.Money::brl((int) $g->sum('amount_cents'));
                foreach ($g as $e) {
                    $lines[] = '• '.$e->description.' — '.Money::brl($e->amount_cents).' (venceu '.$e->due_date->format('d/m/Y').($multi ? ' · '.$e->company->name : '').')';
                }
            }
        }
        if ($d['upcoming']->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '⏳ *A vencer neste mês* — '.Money::brl($d['upcoming_total']).' ('.$d['upcoming']->count().')';
            foreach ($d['upcoming'] as $e) {
                $lines[] = '• '.$e->description.' — '.Money::brl($e->amount_cents).' (vence '.$e->due_date->format('d/m').($multi ? ' · '.$e->company->name : '').')';
            }
        }
        $header = '📌 *Contas em aberto*'.$scope.': '.Money::brl($d['total']).' no total'
            .($d['previous_total'] > 0 ? "\nDe meses anteriores: ".Money::brl($d['previous_total']).' (continuam em aberto até serem pagas — não são copiadas para o mês novo)' : '');
        $footer = 'Para pagar uma conta de um mês específico: "paguei a energia de outubro". Pagamento parcial: "paguei 100 da energia de outubro".'
            .($d['debts_registered'] > 0 ? "\nDívidas cadastradas no painel (financiamentos, cartões): ".Money::brl($d['debts_registered']).'.' : '');

        return $this->paginate($s, $header, $lines, $footer, 'dividas');
    }

    // ------------------------------------------------------------------ corrigir / apagar lançamento (nunca cria)

    /** Lançamentos candidatos: o último registrado por este número, ou os que batem com a descrição e a data citadas. */
    private function candidates(array $s, array $p, CarbonImmutable $today): Collection
    {
        $last = Cache::get($this->lastKey($s));
        $useLast = empty($p['term']) || ! empty($p['last']);
        if ($useLast && $last) {
            $id = $last['op'] === 'pay' ? $last['entry_id'] : ($last['entry_ids'][0] ?? null);
            $e = $id ? Entry::withPending()->with('company')->find($id) : null;

            return $e ? collect([$e]) : collect();
        }
        if (empty($p['term'])) {
            return collect();
        }
        [, $ids] = $this->scope($s, $p);
        $words = array_values(array_filter(explode(' ', trim(CategoryGuesser::norm((string) $p['term']))), fn ($w) => strlen($w) > 2));
        if (! $words) {
            return collect();
        }
        $q = Entry::withPending()->with('company')->whereIn('company_id', $ids)->where(fn ($w) => $w->whereNull('approval_status')->orWhere('approval_status', Entry::PENDING));
        if (! empty($p['target_date'])) {
            $q->whereBetween('due_date', [$p['target_date']['from'], $p['target_date']['to']]);
        } else {
            $q->where('due_date', '>=', $today->subDays(90)->toDateString())->where('due_date', '<=', $today->addMonths(2)->toDateString());
        }
        if (($p['field'] ?? null) === 'pago') {
            $q->where('type', 'despesa')->where('paid', true);
        }
        $rows = $q->orderByDesc('due_date')->limit(300)->get();
        $cat = CategoryGuesser::find((string) $p['term']);
        $hits = $rows->filter(fn ($e) => collect($words)->every(fn ($w) => str_contains(CategoryGuesser::norm($e->description), $w)));
        if ($hits->isEmpty() && $cat && $cat !== 'Outros') {
            $hits = $rows->where('category', $cat);   // "o gasto com combustível" → categoria Combustível
        }

        return $hits->values()->take(9);
    }

    private function editEntry(array $s, array $p, CarbonImmutable $today): array
    {
        if ($deny = $this->denyWrite($s)) {
            return $deny;
        }
        $field = $p['field'] ?? 'valor';
        $value = $field === 'valor' ? ($p['amount_cents'] ?? null) : ($field === 'pago' ? false : ($p['value'] ?? null));
        $list = $this->candidates($s, $p, $today);
        if ($list->isEmpty()) {
            $what = ! empty($p['term']) ? 'com "'.$p['term'].'"'.(! empty($p['target_date']) ? ' nessa data' : '') : 'recente registrado por você';

            return $this->out('🔎 Não encontrei lançamento '.$what.". Nada foi alterado nem criado.\nDiga qual é, por exemplo: \"corrija o estacionamento de ontem para 65\" — ou peça \"todas as despesas do mês\" para ver a lista.", 'corrigir');
        }
        $action = ['op' => 'edit', 'field' => $field, 'value' => $value];
        if ($value === null) {
            $ask = match ($field) {
                'valor' => 'Qual o valor correto?',
                'categoria' => 'Para qual categoria? (ex.: Alimentação, Lazer, Combustível, Moradia)',
                'forma' => 'Qual a forma de pagamento? (Pix, cartão de crédito, cartão de débito, dinheiro, boleto ou transferência)',
                'data' => 'Qual a data correta? (ex.: 15/11)',
                default => 'Qual o novo valor?',
            };
            if ($list->count() === 1) {
                return $this->ask($s, ['kind' => 'edit_value', 'entry_id' => $list->first()->id, 'action' => $action], '✏️ '.$this->pickLine($list->first())."\n".$ask."\nOu responda NÃO para cancelar.", $p);
            }
        }
        if ($list->count() > 1) {
            return $this->ask($s, ['kind' => 'entry_pick', 'options' => $list->pluck('id')->all(), 'action' => $action],
                "Encontrei mais de um lançamento. Qual deles?\n".$list->values()->map(fn ($e, $i) => ($i + 1).' - '.$this->pickLine($e))->implode("\n")."\n\nResponda com o número ou NÃO para cancelar.", $p);
        }
        $e = $list->first();
        // "errei, foi 80" logo depois de lançar: aplica direto (o próprio cliente acabou de registrar); nos demais casos confirma
        $justCreated = empty($p['term']) && Cache::has($this->lastKey($s));
        if ($justCreated && $field === 'valor') {
            return $this->applyEdit($s, $e, $action);
        }

        return $this->ask($s, ['kind' => 'entry_confirm', 'entry_id' => $e->id, 'action' => $action], '✏️ '.$this->describeEdit($e, $action)."\nResponda SIM para confirmar ou NÃO para cancelar.", $p);
    }

    private function deleteEntry(array $s, array $p, CarbonImmutable $today): array
    {
        if ($deny = $this->denyWrite($s)) {
            return $deny;
        }
        $list = $this->candidates($s, $p, $today);
        if ($list->isEmpty()) {
            return $this->out('🔎 Não encontrei '.(! empty($p['term']) ? 'lançamento com "'.$p['term'].'"' : 'lançamento recente seu').'. Nada foi apagado.'
                ."\nDiga qual é, por exemplo: \"apague o gasto com combustível de ontem\".", 'excluir');
        }
        $action = ['op' => 'delete'];
        if ($list->count() > 1) {
            return $this->ask($s, ['kind' => 'entry_pick', 'options' => $list->pluck('id')->all(), 'action' => $action],
                "Encontrei mais de um lançamento. Qual devo apagar?\n".$list->values()->map(fn ($e, $i) => ($i + 1).' - '.$this->pickLine($e))->implode("\n")."\n\nResponda com o número ou NÃO para cancelar.", $p);
        }

        return $this->ask($s, ['kind' => 'entry_confirm', 'entry_id' => $list->first()->id, 'action' => $action],
            '🗑️ Apagar '.$this->pickLine($list->first())."?\nO registro fica na auditoria. Responda SIM para apagar ou NÃO para manter.", $p);
    }

    private function pickLine(Entry $e): string
    {
        $multi = Company::query()->where('active', true)->count() > 1;

        return $e->description.' — '.Money::brl($e->amount_cents).' · '.$e->due_date->format('d/m/Y').' · '.$e->category
            .($e->type === 'despesa' ? ($e->paid ? ' · paga' : ' · em aberto') : ' · receita').($multi ? ' · '.$e->company->name : '');
    }

    private function describeEdit(Entry $e, array $a): string
    {
        return match ($a['field']) {
            'valor' => 'Alterar o valor de '.$e->description.' ('.$e->due_date->format('d/m').') de '.Money::brl($e->amount_cents).' para '.Money::brl((int) $a['value']).'?',
            'categoria' => 'Mudar a categoria de '.$e->description.' ('.Money::brl($e->amount_cents).') de '.$e->category.' para '.$a['value'].'?',
            'forma' => 'Mudar a forma de pagamento de '.$e->description.' ('.Money::brl($e->amount_cents).') para '.$a['value'].'?',
            'data' => 'Mudar a data de '.$e->description.' ('.Money::brl($e->amount_cents).') de '.$e->due_date->format('d/m/Y').' para '.CarbonImmutable::parse($a['value'])->format('d/m/Y').'?',
            'descricao' => 'Mudar a descrição "'.$e->description.'" para "'.$a['value'].'"?',
            'pago' => 'Marcar '.$e->description.' ('.Money::brl($e->amount_cents).', '.$e->due_date->format('d/m').') como NÃO paga (volta para contas em aberto)?',
            default => 'Confirmar a alteração?',
        };
    }

    /** Aplica a alteração confirmada (mesmo serviço do painel: auditoria, permissões e aprovações preservadas). */
    private function applyEdit(array $s, Entry $e, array $a): array
    {
        if ($deny = $this->denyWrite($s)) {
            return $deny;
        }
        $channel = $s['channel'] === 'whatsapp' ? 'whatsapp' : 'web';
        $rules = $this->rules($s);
        if ($e->cost_center_id && $rules['cost_center_ids'] !== null && ! in_array($e->cost_center_id, (array) $rules['cost_center_ids'], true)) {
            return $this->out('🔒 Você não tem permissão para alterar lançamentos deste centro de custo.', 'bloqueado');
        }
        if ($a['op'] === 'delete') {
            if ($e->type === 'despesa' && ! $e->isPending() && ApprovalPolicy::needsApproval($rules, $this->ctx->role(), 'despesa', (int) $e->amount_cents)) {
                return $this->out('🔒 Este lançamento já foi aprovado. Para apagá-lo, peça a um administrador ou gestor.', 'bloqueado');
            }
            $this->finance->delete($e, 'um', $channel);
            Cache::forget($this->lastKey($s));

            return $this->out('🗑️ Apagado: '.$e->description.' — '.Money::brl($e->amount_cents).' ('.$e->due_date->format('d/m/Y').'). Fica registrado na auditoria.', 'excluir', [$e->id]);
        }
        $oldAmount = (int) $e->amount_cents;
        try {
            switch ($a['field']) {
                case 'valor':
                    if ($e->type === 'despesa' && ! $e->isPending() && (int) $a['value'] > $e->amount_cents && ApprovalPolicy::needsApproval($rules, $this->ctx->role(), 'despesa', (int) $a['value'])) {
                        return $this->out('🔒 Esse valor precisa de aprovação. Peça a um administrador ou gestor para alterar no painel.', 'bloqueado');
                    }
                    $this->finance->update($e, ['valor_cents' => (int) $a['value'], 'source' => $channel, 'regras' => $rules]);
                    break;
                case 'categoria':
                    $this->finance->update($e, ['cat' => (string) $a['value'], 'source' => $channel, 'regras' => $rules]);
                    break;
                case 'forma':
                    $this->finance->update($e, ['forma' => (string) $a['value'], 'source' => $channel, 'regras' => $rules]);
                    break;
                case 'data':
                    $this->finance->update($e, ['data' => (string) $a['value'], 'source' => $channel, 'regras' => $rules]);
                    break;
                case 'descricao':
                    $this->finance->update($e, ['desc' => (string) $a['value'], 'source' => $channel, 'regras' => $rules]);
                    break;
                case 'pago':
                    $this->finance->setPaid($e, false, null, $channel);
                    break;
            }
        } catch (BusinessRule $ex) {
            return $this->out('⚠️ '.$ex->getMessage(), 'corrigir');
        }
        $e->refresh();
        $reply = match ($a['field']) {
            'valor' => '✏️ Corrigido: '.$e->description.' de '.Money::brl($oldAmount).' para '.Money::brl($e->amount_cents).'.',
            'pago' => '↩️ '.$e->description.' voltou para *em aberto* ('.Money::brl($e->amount_cents).', vence '.$e->due_date->format('d/m').').',
            default => '✏️ Alterado: '.$this->pickLine($e).'.',
        };

        return $this->out($reply."\nNenhum lançamento novo foi criado.", 'corrigir', [$e->id]);
    }

    // ------------------------------------------------------------------ orçamento por categoria e geral

    private function budgetSet(array $s, array $p, Company $company, CarbonImmutable $today): array
    {
        if ($deny = $this->denyPlanning($s)) {
            return $deny;
        }
        $cents = (int) ($p['amount_cents'] ?? 0);
        if ($cents <= 0) {
            return $this->out('Qual o valor do limite? Ex.: "lazer até 300 reais por mês" ou "quero gastar no máximo 3 mil por mês".', 'orcamento_definir');
        }
        $cat = $p['category'] ?? null;
        $key = $cat ?? '';
        $label = $cat ? 'o limite de *'.$cat.'*' : 'o *orçamento geral* (todas as despesas)';
        $cur = $today->format('Y-m');
        $scope = $p['month_only'] ?? null;                         // 1.1.14: true = só um mês · false = todo mês · null = não disse
        $target = ($p['budget_month'] ?? null) ?: $cur;
        $recurring = Budget::query()->where('company_id', $company->id)->where('category', $key)->where('period', 'mes')->first();
        $specific = Budget::query()->where('company_id', $company->id)->where('category', $key)->where('period', Budget::monthKey($cur))->where('amount_cents', '>', 0)->first();
        $base = ['op' => 'budget_set', 'company_id' => $company->id, 'category' => $key, 'cents' => $cents];
        $tail = "\nVocê recebe avisos ao chegar em 80% e 100% (os lançamentos acima do limite continuam sendo registrados).";

        if ($scope === true) {
            $old = Budget::query()->where('company_id', $company->id)->where('category', $key)->where('period', Budget::monthKey($target))->where('amount_cents', '>', 0)->first() ?? $recurring;

            return $this->ask($s, ['kind' => 'planning_confirm', 'action' => $base + ['month' => $target]],
                '🎯 '.($old ? 'Alterar '.$label.' *somente em '.Months::label($target).'*: de '.Money::brl($old->amount_cents).' para ' : 'Definir '.$label.' *somente em '.Months::label($target).'*: ').Money::brl($cents).' — '.$company->name.'?'
                .($recurring ? "\nO limite de todo mês (".Money::brl($recurring->amount_cents).') não muda nos outros meses.' : '').$tail."\nResponda SIM para confirmar ou NÃO para cancelar.", $p);
        }
        if ($specific) {
            // há um limite SÓ deste mês além (ou no lugar) do de todo mês: explica e pergunta qual alterar — nunca confirma outra coisa
            $m = Months::label($cur);
            $next = Months::label(Months::add($cur, 1));

            return $this->ask($s, ['kind' => 'budget_scope', 'action' => $base, 'month' => $cur],
                '🎯 Em '.$m.' vale um limite específico de '.($cat ? $cat : 'orçamento geral').' de '.Money::brl($specific->amount_cents)
                .($recurring ? ', e o de todo mês é '.Money::brl($recurring->amount_cents) : '').".\nO que você quer alterar para ".Money::brl($cents).'?'
                ."\n1 - Só ".$m.' (o de todo mês '.($recurring ? 'continua '.Money::brl($recurring->amount_cents) : 'não é criado').')'
                ."\n2 - Todo mês, já valendo em ".$m.' (o limite específico de '.$m.' deixa de valer)'
                ."\n3 - Todo mês a partir de ".$next.' ('.$m.' continua com '.Money::brl($specific->amount_cents).')'
                ."\n\nResponda 1, 2 ou 3 (ou NÃO para cancelar).", $p);
        }
        $when = 'todo mês (até você mudar ou retirar)';

        return $this->ask($s, ['kind' => 'planning_confirm', 'action' => $base + ['month' => null]],
            '🎯 '.($recurring ? 'Alterar '.$label.' de '.Money::brl($recurring->amount_cents).' para ' : 'Definir '.$label.' em ').Money::brl($cents).', '.$when.' — '.$company->name.'?'
            .$tail."\nResponda SIM para confirmar ou NÃO para cancelar.", $p);
    }

    private function budgetRemove(array $s, array $p, Company $company, CarbonImmutable $today): array
    {
        if ($deny = $this->denyPlanning($s)) {
            return $deny;
        }
        $cat = $p['category'] ?? '';
        $b = Budget::effective($company->id, $today->format('Y-m'))->get($cat);
        if (! $b) {
            return $this->out('Não há '.($cat ? 'limite de '.$cat : 'orçamento geral').' ativo em '.$company->name.'.', 'orcamento_remover');
        }

        return $this->ask($s, ['kind' => 'planning_confirm', 'action' => ['op' => 'budget_remove', 'company_id' => $company->id, 'category' => $cat, 'month' => ! empty($p['month_only']) ? $today->format('Y-m') : null]],
            '🗑️ Retirar '.($cat ? 'o limite de '.$cat : 'o orçamento geral').' ('.Money::brl($b->amount_cents).')'.(! empty($p['month_only']) ? ' só neste mês' : '').' — '.$company->name."?\nO histórico de lançamentos não muda. Responda SIM ou NÃO.", $p);
    }

    private function budgetShow(array $p, Company $company, CarbonImmutable $today): array
    {
        $text = $this->planner()->budgetsText($company, $today, $p['category'] ?? null);

        return $this->out($text ?? ('Você ainda não tem '.(! empty($p['category']) ? 'limite para '.$p['category'] : 'limites de gasto').' em '.$company->name.' (é opcional).'
            ."\nPara criar: \"lazer até 300 reais por mês\" ou \"quero gastar no máximo 3 mil por mês\"."), 'orcamento_consulta');
    }

    // ------------------------------------------------------------------ quanto posso gastar / simulação

    private function canSpendReply(array $s, array $p, Company $company, CarbonImmutable $today): array
    {
        $c = $this->planner()->canSpend($company, $today, $p['amount_cents'] ?? null, $p['category'] ?? null);
        $pos = $c['position'];
        $lines = [];
        if ($c['amount'] !== null) {
            // "Posso gastar 200 numa festa?"
            $lines[] = '🤔 *Gasto de '.Money::brl($c['amount']).'*'.(! empty($p['category']) ? ' ('.$p['category'].')' : '').' — '.$company->name;
            if ($cat = $c['category']) {
                $lines[] = 'Seu limite de '.$cat['category'].' é de '.Money::brl($cat['limit']).' e você já gastou '.Money::brl($cat['spent']).'.';
                if ($c['category_after'] < 0) {
                    $lines[] = 'Caso gaste mais '.Money::brl($c['amount']).', ultrapassará esse limite em '.Money::brl(-$c['category_after']).'.';
                } else {
                    $lines[] = 'Depois desse gasto, ainda sobrariam '.Money::brl($c['category_after']).' no limite.';
                }
            } elseif (! empty($p['category'])) {
                $lines[] = 'Você não tem limite definido para '.$p['category'].' (é opcional).';
            }
            if ($g = $c['general']) {
                $after = $g['available'] - $c['amount'];
                $lines[] = $after < 0 ? 'No orçamento geral do mês, passaria do limite em '.Money::brl(-$after).'.' : 'No orçamento geral do mês, ainda sobrariam '.Money::brl($after).'.';
            }
            if ($c['has_income']) {
                $after = $c['cash_available'] - $c['amount'];
                $lines[] = 'Pela previsão do mês (entradas − contas, incluindo atrasadas'.($c['saving_goal'] ? ' e a meta de economia' : '').'), '.($after >= 0 ? 'sobrariam cerca de '.Money::brl($after).'.' : 'faltariam cerca de '.Money::brl(-$after).'.');
            }
            if ($c['open_bills'] > 0) {
                $lines[] = 'Você também possui '.Money::brl($c['open_bills']).' em contas pendentes'.($pos['overdue_prev'] > 0 ? ' (sendo '.Money::brl($pos['overdue_prev']).' de meses anteriores)' : '').'.';
            }
            $free = $c['free'];
            if ($free === null) {
                $lines[] = '';
                $lines[] = 'ℹ️ Ainda não há receitas nem limites registrados neste mês, então não consigo dizer com segurança se cabe no orçamento. Registre suas entradas ou crie um limite (ex.: "lazer até 300 por mês").';
            } elseif ($free - $c['amount'] < 0 || ($c['category'] && $c['category_after'] < 0)) {
                $ok = max(0, min($free, $c['category'] ? $c['category']['available'] : $free));
                $lines[] = '';
                $lines[] = '💡 Recomendo '.($c['open_bills'] > 0 ? 'priorizar as contas pendentes e ' : '').($ok > 0 ? 'avaliar um gasto de até '.Money::brl($ok).'.' : 'adiar esse gasto, se possível.');
            } else {
                $lines[] = '';
                $lines[] = '✅ Pelos seus números, esse gasto cabe no mês'.($c['open_bills'] > 0 ? ' — só garanta antes as contas pendentes.' : '.');
            }
            $lines[] = '_Estimativa com base nos lançamentos registrados; não considera gastos que ainda não foram lançados._';

            return $this->out(implode("\n", $lines), 'posso_gastar');
        }
        // "Quanto ainda posso gastar?" / "por dia até o fim do mês?"
        $lines[] = '💰 *Quanto ainda pode gastar em '.Months::label($pos['month']).'* — '.$company->name;
        if ($cat = $c['category']) {
            $lines[] = 'Limite de '.$cat['category'].': '.Money::brl($cat['limit']).' · gasto '.Money::brl($cat['spent']).' · '.($cat['available'] >= 0 ? 'disponível '.Money::brl($cat['available']) : 'acima do limite '.Money::brl(-$cat['available']));
        }
        if ($g = $c['general']) {
            $lines[] = 'Orçamento geral: '.Money::brl($g['limit']).' · usado '.Money::brl($g['spent']).' ('.Planner::pct($g['pct']).') · '.($g['available'] >= 0 ? 'restante '.Money::brl($g['available']) : 'excedido em '.Money::brl(-$g['available']));
        }
        $lines[] = 'Entradas: recebidas '.Money::brl($pos['received']).($pos['forecast_income'] > 0 ? ' + previstas '.Money::brl($pos['forecast_income']) : '');
        $lines[] = 'Despesas do mês: pagas '.Money::brl($pos['paid']).($pos['paid_prev'] > 0 ? ' (inclui '.Money::brl($pos['paid_prev']).' de contas de meses anteriores)' : '').' + a pagar '.Money::brl($pos['pending']).($pos['overdue_prev'] > 0 ? ' · atrasadas de meses anteriores '.Money::brl($pos['overdue_prev']) : '');
        if ($c['saving_goal'] > 0) {
            $lines[] = 'Meta de economia reservada: '.Money::brl($c['saving_goal']);
        }
        if ($c['free'] === null) {
            $lines[] = '';
            $lines[] = 'ℹ️ Sem receitas nem orçamento registrados neste mês, não dá para calcular quanto ainda pode gastar. Registre as entradas (ex.: "recebi 3.000 de salário") ou defina um orçamento (ex.: "quero gastar no máximo 3 mil por mês").';
        } else {
            $lines[] = '';
            $lines[] = $c['free'] >= 0 ? '👉 *Disponível para gastar: '.Money::brl($c['free']).'*' : '⚠️ *Sem folga: faltam '.Money::brl(-$c['free']).'* para cobrir as contas'.($c['general'] ? ' / o orçamento' : '').'.';
            if ($c['free'] > 0 && $pos['days_left'] > 0) {
                $lines[] = ($p['per_day'] ?? false ? '📅 ' : '').'Isso dá cerca de '.Money::brl($c['per_day']).' por dia nos '.$pos['days_left'].' dias que faltam (contando hoje).';
            }
        }

        return $this->out(implode("\n", $lines), 'posso_gastar');
    }

    /** "Se eu seguir essas sugestões, quanto ficará meu saldo?" — responde SÓ a pergunta (sem repetir a análise). */
    private function simulate(array $s, Company $company, CarbonImmutable $today): array
    {
        $a = $this->advisor->savingsAnalysis($company, $today, null);
        $pos = $this->planner()->position([$company->id], $today);
        $saving = (int) $a['saving'];
        $lines = ['🧮 *Simulação — '.$company->name.'*'];
        if ($saving <= 0) {
            $lines[] = 'Pelas suas despesas atuais não há uma redução sugerida que mude o saldo de forma relevante.';
        } else {
            $lines[] = 'Seguindo as sugestões de redução ('.collect($a['cuts'])->map(fn ($c) => $c['categoria'].' −'.$c['taxa'].'%')->implode(', ').'), a economia estimada é de cerca de '.Money::brl($saving).($a['mode'] === 'historico' ? ' por mês' : '').'.';
        }
        $lines[] = 'Sobra prevista do mês hoje: '.Money::brl($pos['forecast_balance']).' (entradas '.Money::brl($pos['income']).' − contas '.Money::brl($pos['expenses'] + $pos['overdue_prev']).').';
        if ($saving > 0) {
            $lines[] = '👉 *Com as reduções: cerca de '.Money::brl($pos['forecast_balance'] + $saving).'*.';
        }
        if ($pos['income'] === 0) {
            $lines[] = 'ℹ️ Não há receitas registradas neste mês; registre suas entradas para a simulação ficar completa.';
        }
        $lines[] = '_Estimativa: depende de as reduções realmente acontecerem e de não surgirem gastos novos._';

        return $this->out(implode("\n", $lines), 'simular');
    }

    // ------------------------------------------------------------------ metas financeiras

    private function goalSet(array $s, array $p, Company $company, CarbonImmutable $today): array
    {
        if ($deny = $this->denyPlanning($s)) {
            return $deny;
        }
        $kind = $p['goal_kind'] ?? 'juntar';
        $cents = (int) ($p['amount_cents'] ?? 0);
        $desc = $kind === 'economia_mensal' ? 'economizar '.Money::brl($cents).' por mês' : FinancialGoal::KINDS[$kind].' — '.Money::brl($cents).($p['deadline'] ? ' até '.CarbonImmutable::parse($p['deadline'])->format('m/Y') : '');

        return $this->ask($s, ['kind' => 'planning_confirm', 'action' => ['op' => 'goal_set', 'company_id' => $company->id, 'goal_kind' => $kind, 'cents' => $cents,
            'name' => $p['goal_name'] ?? FinancialGoal::KINDS[$kind], 'deadline' => $p['deadline'] ?? null]],
            '🎯 Criar a meta "'.($p['goal_name'] ?? FinancialGoal::KINDS[$kind]).'": '.$desc.' — '.$company->name.'?'
            ."\nO valor guardado só conta quando você informar (ex.: \"guardei 200 para a meta\"). Responda SIM ou NÃO.", $p);
    }

    private function goalContribute(array $s, array $p, Company $company, CarbonImmutable $today): array
    {
        if ($deny = $this->denyPlanning($s)) {
            return $deny;
        }
        $goals = FinancialGoal::query()->where('company_id', $company->id)->where('active', true)->get();
        if ($goals->isEmpty()) {
            return $this->out('Você ainda não tem metas em '.$company->name.'. Para criar: "quero juntar 10 mil até dezembro" ou "quero economizar 500 por mês".', 'meta_aporte');
        }
        $term = (string) ($p['goal_term'] ?? '');
        $hit = $term !== '' ? $goals->filter(fn ($g) => str_contains(CategoryGuesser::norm($g->name), trim(CategoryGuesser::norm($term))) || str_contains(CategoryGuesser::norm($term), trim(CategoryGuesser::norm($g->name)))) : collect();
        $goal = $hit->count() === 1 ? $hit->first() : ($goals->count() === 1 ? $goals->first() : null);
        if (! $goal) {
            return $this->ask($s, ['kind' => 'goal_pick', 'options' => $goals->pluck('id')->all(), 'cents' => (int) $p['amount_cents']],
                'Para qual meta é o valor de '.Money::brl((int) $p['amount_cents'])."?\n".$goals->values()->map(fn ($g, $i) => ($i + 1).' - '.$g->name)->implode("\n")."\n\nResponda com o número.", $p);
        }

        return $this->executePlanning($s, ['op' => 'goal_add', 'goal_id' => $goal->id, 'cents' => (int) $p['amount_cents']]);
    }

    private function goalShow(Company $company, CarbonImmutable $today): array
    {
        $goals = $this->planner()->goals($company, $today);
        if (! $goals) {
            return $this->out('Você ainda não tem metas financeiras em '.$company->name.' (é opcional).'
                ."\nExemplos: \"quero economizar 500 reais todo mês\", \"quero juntar 10 mil até dezembro para viajar\", \"reserva de emergência de 6 mil\".", 'meta_consulta');
        }
        $lines = ['🎯 *Metas — '.$company->name.'*'];
        foreach ($goals as $g) {
            $lines[] = '';
            $lines[] = '*'.$g['name'].'*'.($g['kind'] === 'economia_mensal' ? ' (por mês)' : '');
            $lines[] = 'Meta: '.Money::brl($g['target']).($g['deadline'] ? ' até '.$g['deadline'] : '');
            $lines[] = 'Guardado (informado por você): '.Money::brl($g['saved']).' · falta '.Money::brl($g['remaining']).' · '.Planner::pct($g['pct']);
            if ($g['monthly'] && $g['kind'] !== 'economia_mensal') {
                $lines[] = 'Para chegar no prazo: cerca de '.Money::brl($g['monthly']).' por mês ('.$g['months_left'].' meses).';
            }
            if ($g['kind'] === 'economia_mensal') {
                $lines[] = 'Sobra prevista do mês (estimativa, não é dinheiro guardado): '.Money::brl($g['estimated']).'.';
            }
        }

        return $this->out(implode("\n", $lines), 'meta_consulta');
    }

    // ------------------------------------------------------------------ consultor

    private function consult(array $s, array $p, Company $company, CarbonImmutable $today): array
    {
        $pos = $this->planner()->position([$company->id], $today);
        $debts = $this->planner()->debts([$company->id], $today);
        $lines = [];
        switch ($p['topic'] ?? '') {
            case 'pagar_contas':
                $needed = $pos['pending'] + $pos['overdue_prev'];
                $cash = $pos['received'] - $pos['paid'] + $pos['forecast_income'];
                $lines[] = '📋 *Contas do mês — '.$company->name.'*';
                $lines[] = 'Contas a pagar: '.Money::brl($pos['pending']).($pos['overdue_prev'] ? ' + atrasadas de meses anteriores '.Money::brl($pos['overdue_prev']) : '').' = '.Money::brl($needed).'.';
                $lines[] = 'Dinheiro do mês (recebido − pago + a receber): '.Money::brl($cash).'.';
                if ($pos['income'] === 0) {
                    $lines[] = 'ℹ️ Não há receitas registradas neste mês, então não consigo afirmar. Registre suas entradas para uma resposta segura.';
                } else {
                    $lines[] = $cash >= $needed ? '✅ Pelos lançamentos registrados, dá para pagar todas as contas e sobram cerca de '.Money::brl($cash - $needed).'.'
                        : '⚠️ Pelos lançamentos registrados, faltam cerca de '.Money::brl($needed - $cash).'. Priorize as essenciais e as atrasadas.';
                }
                break;
            case 'priorizar':
                $lines[] = '🧭 *Prioridades agora — '.$company->name.'*';
                $i = 1;
                if ($debts['overdue']->isNotEmpty()) {
                    $lines[] = ($i++).'. Regularizar as contas atrasadas: '.Money::brl($debts['overdue_total']).' ('.$debts['overdue']->count().'), começando pelas mais antigas — atrasos geram juros e multa.';
                }
                $soon = $debts['upcoming']->filter(fn ($e) => $e->due_date->lte($today->addDays(7)));
                if ($soon->isNotEmpty()) {
                    $lines[] = ($i++).'. Separar '.Money::brl((int) $soon->sum('amount_cents')).' para as '.$soon->count().' conta(s) que vencem nos próximos 7 dias.';
                }
                $over = collect($this->planner()->budgets($company, $today))->filter(fn ($b) => $b['pct'] >= 80);
                foreach ($over as $b) {
                    $lines[] = ($i++).'. Segurar gastos em '.$b['label'].': '.Planner::pct($b['pct']).' do limite usado.';
                }
                if ($pos['forecast_balance'] < 0) {
                    $lines[] = ($i++).'. A previsão do mês está negativa em '.Money::brl(-$pos['forecast_balance']).': evite gastos não essenciais.';
                }
                if ($i === 1) {
                    $lines[] = '✅ Nenhuma urgência: sem contas atrasadas e sem limites estourados. Bom momento para guardar parte da sobra'.($pos['forecast_balance'] > 0 ? ' (previsão do mês: '.Money::brl($pos['forecast_balance']).')' : '').'.';
                }
                break;
            case 'ganhar':
                $needed = $pos['expenses'] + $pos['overdue_prev'];
                $lines[] = '💼 *Para cobrir as contas — '.$company->name.'*';
                $lines[] = 'Despesas do mês '.Money::brl($pos['expenses']).($pos['overdue_prev'] ? ' + atrasadas de meses anteriores '.Money::brl($pos['overdue_prev']) : '').' = '.Money::brl($needed).'.';
                $lines[] = 'Entradas do mês (recebidas + previstas): '.Money::brl($pos['income']).'.';
                $lines[] = $pos['income'] >= $needed ? '✅ As entradas registradas já cobrem tudo, com sobra de '.Money::brl($pos['income'] - $needed).'.' : '👉 Precisaria de mais '.Money::brl($needed - $pos['income']).' em entradas neste mês.';
                if ($debts['debts_registered'] > 0) {
                    $lines[] = 'Dívidas cadastradas no painel (financiamentos, cartões): '.Money::brl($debts['debts_registered']).' — veja o plano de quitação no painel.';
                }
                break;
            case 'quanto_economizar':
                $a = $this->advisor->savingsAnalysis($company, $today, null);
                $goal = $this->planner()->monthlySavingGoal($company);
                $lines[] = '💰 *Quanto economizar — '.$company->name.'*';
                if ($goal > 0) {
                    $lines[] = 'Sua meta é economizar '.Money::brl($goal).' por mês; a sobra prevista do mês é de '.Money::brl($pos['forecast_balance']).($pos['forecast_balance'] >= $goal ? ' — dá para cumprir.' : ' — faltam '.Money::brl($goal - $pos['forecast_balance']).'.');
                }
                if ($pos['forecast_balance'] < 0) {
                    $lines[] = 'Para fechar o mês no zero, precisa economizar (ou receber a mais) cerca de '.Money::brl(-$pos['forecast_balance']).'.';
                }
                $lines[] = $a['saving'] > 0 ? 'Com as reduções sugeridas, a economia estimada é de cerca de '.Money::brl($a['saving']).'. Mande "onde posso economizar?" para ver os detalhes.'
                    : 'Ainda não há uma redução clara a sugerir pelos lançamentos registrados.';
                if (! $goal) {
                    $lines[] = 'Dica: defina uma meta, por exemplo "quero economizar 500 reais todo mês".';
                }
                break;
            default:
                return $this->advise($s, ['intent' => 'economia', 'period' => null] + $p, $today, $company->id);
        }
        $lines[] = '_Com base nos lançamentos registrados; estimativas, não garantias._';

        return $this->out(implode("\n", $lines), 'consultor');
    }

    // ------------------------------------------------------------------ preferências (recursos opcionais)

    private function preference(array $s, array $p, CarbonImmutable $today, ?string $companyId): array
    {
        if ($deny = $this->denyPlanning($s)) {
            return $deny;
        }
        $key = (string) ($p['pref'] ?? '');
        $on = (bool) ($p['on'] ?? true);
        if (in_array($key, ['weekly_report', 'monthly_report'], true)) {
            $pref = ReportPreference::query()->firstOrNew(['account_id' => $s['account_id']]);
            $pref->{$key === 'weekly_report' ? 'weekly' : 'monthly'} = $on;
            $pref->save();
            app(AuditLogger::class)->log('preferencia.relatorio', $pref, [$key => $on], channel: $s['channel'] === 'whatsapp' ? 'whatsapp' : 'web');

            return $this->out(($on ? '✅ Ativado' : '⏸️ Desativado').': relatório '.($key === 'weekly_report' ? 'semanal' : 'mensal').' automático. O histórico não muda.', 'preferencia');
        }
        $company = $this->entity($s, $p, $companyId);
        if (is_array($company)) {
            return $company;
        }
        $keys = $key === 'all_alerts' ? ['budget_alerts', 'due_reminders', 'overdue_alerts', 'debt_summary', 'receivable_alerts', 'risk_alerts', 'goal_alerts'] : [$key];
        $changes = array_fill_keys($keys, $on);
        if ($key === 'due_reminders' && ! empty($p['days'])) {
            $changes['due_days'] = (int) $p['days'];
        }
        $new = CompanySetting::savePlanning($company->id, $changes);
        app(AuditLogger::class)->log('preferencia.planejamento', $company, ['alterado' => $changes], channel: $s['channel'] === 'whatsapp' ? 'whatsapp' : 'web');
        $names = ['budget_alerts' => 'avisos de limite', 'due_reminders' => 'lembretes de vencimento ('.$new['due_days'].' dias antes)', 'overdue_alerts' => 'alertas de contas atrasadas',
            'debt_summary' => 'resumo de dívidas antigas', 'receivable_alerts' => 'avisos de valores a receber', 'risk_alerts' => 'alertas de risco de saldo', 'goal_alerts' => 'acompanhamento de metas', 'consultant' => 'consultoria personalizada'];
        $proactive = $on && array_intersect($keys, ['due_reminders', 'overdue_alerts', 'debt_summary', 'receivable_alerts', 'risk_alerts', 'goal_alerts']);

        return $this->out(($on ? '✅ Ativado' : '⏸️ Desativado').' em '.$company->name.': '.implode(', ', array_map(fn ($k) => $names[$k] ?? $k, $keys)).'.'
            .($proactive ? "\nOs avisos automáticos saem às ".sprintf('%02d', $new['notify_hour']).'h pelo WhatsApp (modelo aprovado pela Meta) para números que aceitaram receber lembretes. Ajuste horário e frequência no painel, em Planejamento.' : '')
            ."\nNada do seu histórico foi apagado.", 'preferencia');
    }

    // ------------------------------------------------------------------ confirmações e execução

    /** Somente quem lança (administrador/gestor/financeiro) altera limites, metas e preferências; consulta só lê. */
    private function denyPlanning(array $s): ?array
    {
        if ($deny = $this->denyWrite($s)) {
            return $deny;
        }
        $rules = $this->rules($s);
        if ($rules['cost_center_ids'] !== null || ! empty($rules['requires_approval']) || in_array($this->ctx->role(), ['consulta', 'contador'], true)) {
            return $this->out('🔒 Limites, metas e alertas são definidos por um administrador ou gestor da conta.', 'bloqueado');
        }

        return null;
    }

    private function executePlanning(array $s, array $a): array
    {
        if ($deny = $this->denyPlanning($s)) {
            return $deny;
        }
        $channel = $s['channel'] === 'whatsapp' ? 'whatsapp' : 'web';
        $audit = app(AuditLogger::class);
        switch ($a['op']) {
            case 'budget_set':
                $company = Company::query()->findOrFail($a['company_id']);
                $today = CarbonImmutable::today();
                $period = $a['month'] ? Budget::monthKey($a['month']) : 'mes';
                $b = Budget::query()->firstOrNew(['company_id' => $company->id, 'period' => $period, 'category' => $a['category']]);
                $b->amount_cents = (int) $a['cents'];
                $b->save();
                if (! empty($a['drop_month'])) {
                    // 1.1.14 (opção 2): todo mês já valendo neste mês — o limite específico deste mês deixa de valer
                    Budget::query()->where('company_id', $company->id)->where('category', $a['category'])->where('period', Budget::monthKey($a['drop_month']))->delete();
                }
                $audit->log('meta.salvar', $company, ['metas' => Budget::query()->where('company_id', $company->id)->get(['period', 'category', 'amount_cents'])->toArray()], channel: $channel);
                // 1.1.14: mostra o limite EFETIVAMENTE aplicado (o específico do mês prevalece sobre o de todo mês)
                $cur = $today->format('Y-m');
                $eff = Budget::effective($company->id, $cur)->get($a['category']);
                $what = $a['category'] === '' ? 'Orçamento geral' : 'Limite de '.$a['category'];
                $applied = $a['month'] && $a['month'] !== $cur
                    ? $what.' de '.Months::label($a['month']).': '.Money::brl((int) $a['cents']).' (só nesse mês). Em '.Months::label($cur).' continua valendo '.($eff ? Money::brl($eff->amount_cents) : 'sem limite').'.'
                    : 'Limite aplicado em '.Months::label($cur).': '.($eff ? Money::brl($eff->amount_cents).($eff->period === 'mes' ? ' (todo mês)' : ' (só este mês)') : 'sem limite').'.'
                        .($eff && $eff->id !== $b->id ? ' O novo valor de todo mês ('.Money::brl($b->amount_cents).') vale a partir de '.Months::label(Months::add($cur, 1)).'.' : '');
                $show = $this->planner()->budgetsText($company, $today, $a['category'] === '' ? null : $a['category']);
                // 1.1.13/1.1.14: gastos que já existem no mês contam na hora — aviso explícito se o limite já está comprometido
                $alert = $eff ? $this->planner()->immediateAlert($company, $eff, $today) : null;

                return $this->out('✅ Limite salvo. '.$applied.($alert ? "\n\n".$alert : '').($show ? "\n\n".$show : ''), 'orcamento_definir');
            case 'budget_remove':
                $company = Company::query()->findOrFail($a['company_id']);
                if ($a['month']) {
                    // só neste mês: limite 0 = sem limite no mês (o mensal continua valendo nos próximos)
                    Budget::query()->updateOrCreate(['company_id' => $company->id, 'period' => Budget::monthKey($a['month']), 'category' => $a['category']], ['amount_cents' => 0]);
                } else {
                    Budget::query()->where('company_id', $company->id)->where('category', $a['category'])->where(fn ($q) => $q->where('period', 'mes')->orWhere('period', 'like', 'M%'))->delete();
                }
                $audit->log('meta.salvar', $company, ['metas' => Budget::query()->where('company_id', $company->id)->get(['period', 'category', 'amount_cents'])->toArray()], channel: $channel);

                return $this->out('🗑️ Limite retirado'.($a['month'] ? ' neste mês' : '').'. Seus lançamentos e o histórico continuam iguais.', 'orcamento_remover');
            case 'goal_set':
                $company = Company::query()->findOrFail($a['company_id']);
                $g = FinancialGoal::query()->create(['company_id' => $company->id, 'name' => mb_substr((string) $a['name'], 0, 80), 'kind' => $a['goal_kind'],
                    'target_cents' => (int) $a['cents'], 'deadline' => $a['deadline'], 'active' => true]);
                $audit->log('meta_financeira.criar', $g, ['nome' => $g->name, 'tipo' => $g->kind, 'valor' => $g->target_cents, 'prazo' => $a['deadline']], channel: $channel);

                return $this->goalShow($company, CarbonImmutable::today());
            case 'goal_add':
                $g = FinancialGoal::query()->findOrFail($a['goal_id']);
                $c = GoalContribution::query()->create(['company_id' => $g->company_id, 'goal_id' => $g->id, 'amount_cents' => (int) $a['cents'], 'date' => CarbonImmutable::today()->toDateString(), 'channel' => $channel]);
                $audit->log('meta_financeira.aporte', $g, ['valor' => $c->amount_cents], channel: $channel);
                $info = collect($this->planner()->goals($g->company, CarbonImmutable::today()))->first(fn ($x) => $x['goal']->id === $g->id);

                return $this->out('💰 Registrado: '.Money::brl($c->amount_cents).' na meta "'.$g->name.'". Guardado: '.Money::brl($info['saved']).' de '.Money::brl($info['target']).' ('.Planner::pct($info['pct']).").\nIsso não cria despesa nem receita.", 'meta_aporte');
        }

        return $this->out('Nada foi alterado.', 'nao');
    }

    /** Respostas às perguntas do planejamento (escolha da lista, valor, SIM). null = não é resposta a isso. */
    private function resolvePlanningPending(array $s, $pending, array $p, string $text): ?array
    {
        $data = $pending->payload;
        $kind = $data['kind'];
        if (! in_array($kind, ['entry_pick', 'entry_confirm', 'edit_value', 'planning_confirm', 'goal_pick', 'pay_mode', 'budget_scope'], true)) {
            return null;
        }
        if ($kind === 'budget_scope' && $p['intent'] === 'escolha' && in_array($p['choice'], [1, 2, 3], true)) {
            $pending->delete();
            $a = $data['action'];

            return $this->executePlanning($s, match ($p['choice']) {
                1 => $a + ['month' => $data['month']],
                2 => $a + ['month' => null, 'drop_month' => $data['month']],
                3 => $a + ['month' => null],
            });
        }
        if ($kind === 'planning_confirm' && $p['intent'] === 'sim') {
            $pending->delete();

            return $this->executePlanning($s, $data['action']);
        }
        if ($kind === 'goal_pick' && $p['intent'] === 'escolha') {
            $id = $data['options'][$p['choice'] - 1] ?? null;
            if (! $id) {
                return $this->out('Número inválido. Responda com um dos números da lista ou NÃO para cancelar.', 'escolha', pending: true);
            }
            $pending->delete();

            return $this->executePlanning($s, ['op' => 'goal_add', 'goal_id' => $id, 'cents' => (int) $data['cents']]);
        }
        if ($kind === 'entry_pick' && $p['intent'] === 'escolha') {
            $id = $data['options'][$p['choice'] - 1] ?? null;
            $e = $id ? Entry::withPending()->with('company')->find($id) : null;
            if (! $e) {
                return $this->out('Número inválido. Responda com um dos números da lista ou NÃO para cancelar.', 'escolha', pending: true);
            }
            $pending->delete();
            $a = $data['action'];
            if ($a['op'] === 'edit' && $a['value'] === null) {
                return $this->ask($s, ['kind' => 'edit_value', 'entry_id' => $e->id, 'action' => $a], '✏️ '.$this->pickLine($e)."\nQual o novo valor? Ou responda NÃO para cancelar.", $data['parsed'] ?? []);
            }

            return $this->ask($s, ['kind' => 'entry_confirm', 'entry_id' => $e->id, 'action' => $a],
                ($a['op'] === 'delete' ? '🗑️ Apagar '.$this->pickLine($e).'?' : '✏️ '.$this->describeEdit($e, $a))."\nResponda SIM para confirmar ou NÃO para cancelar.", $data['parsed'] ?? []);
        }
        if ($kind === 'entry_confirm' && $p['intent'] === 'sim') {
            $pending->delete();
            $e = Entry::withPending()->with('company')->find($data['entry_id']);
            if (! $e) {
                return $this->out('Esse lançamento não existe mais. Nada foi alterado.', 'corrigir');
            }

            return $this->applyEdit($s, $e, $data['action']);
        }
        if ($kind === 'edit_value') {
            $a = $data['action'];
            $value = match ($a['field']) {
                'valor' => $this->rules->amountOf($text),
                'categoria' => CategoryGuesser::find($text) ?: CategoryGuesser::find($text, 'receita'),
                'forma' => PtText::method($text)[1] ?? null,
                'data' => preg_match('/(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?/', $text, $m) && checkdate((int) $m[2], (int) $m[1], isset($m[3]) ? ((int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3]) : (int) date('Y'))
                    ? sprintf('%04d-%02d-%02d', isset($m[3]) ? ((int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3]) : (int) date('Y'), (int) $m[2], (int) $m[1]) : null,
                default => trim($text) ?: null,
            };
            if ($value === null || $value === '' || $value === 0) {
                return mb_strlen($text) < 30 ? $this->out('Não entendi. Mande só o novo valor ou NÃO para cancelar.', 'pergunta', pending: true) : null;
            }
            $pending->delete();
            $e = Entry::withPending()->with('company')->find($data['entry_id']);
            if (! $e) {
                return $this->out('Esse lançamento não existe mais. Nada foi alterado.', 'corrigir');
            }
            $a['value'] = $value;

            return $this->ask($s, ['kind' => 'entry_confirm', 'entry_id' => $e->id, 'action' => $a], '✏️ '.$this->describeEdit($e, $a)."\nResponda SIM para confirmar ou NÃO para cancelar.", $data['parsed'] ?? []);
        }
        if ($kind === 'pay_mode' && $p['intent'] === 'escolha' && in_array($p['choice'], [1, 2], true)) {
            $pending->delete();

            return $this->execute($s, ['op' => 'pay', 'entry_id' => $data['entry_id'], 'amount_cents' => $data['amount_cents'], 'settle' => $p['choice'] === 2, 'forma' => $data['forma'] ?? null]);
        }
        if (in_array($p['intent'], ['sim', 'escolha'], true) || ($kind === 'budget_scope' && $p['intent'] === 'desconhecido')) {
            return $this->out(in_array($kind, ['entry_confirm', 'planning_confirm'], true) ? 'Responda SIM ou NÃO.' : ($kind === 'budget_scope' ? 'Responda 1, 2 ou 3 (ou NÃO para cancelar).' : 'Responda com o número da lista ou NÃO para cancelar.'), $p['intent'], pending: true);
        }

        return null;
    }
}
