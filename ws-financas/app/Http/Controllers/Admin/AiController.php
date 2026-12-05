<?php

namespace App\Http\Controllers\Admin;

use App\Core\Audit\AuditLogger;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AiProvider;
use App\Models\AiUsageLog;
use App\Models\Membership;
use App\Models\PlatformSetting;
use App\Services\Ai\AiCatalog;
use App\Services\Ai\AiGateway;
use App\Services\Assistant\Assistant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Inteligência Artificial (proprietário): fornecedores, chaves (criptografadas; só os 4 últimos caracteres aparecem),
 * modelos, teste de conexão, principal/secundário e acompanhamento de consumo, erros e custo estimado.
 * Tudo pelo painel — sem editar código nem o .env.
 */
class AiController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(AiGateway::tablesReady(), 503, 'Conclua a atualização para a 1.1.9 (migração pendente).');
        $rows = AiProvider::query()->get()->keyBy('code');
        $month = (string) $request->query('mes', now()->format('Y-m'));
        $month = preg_match('/^\d{4}-\d{2}$/', $month) ? $month : now()->format('Y-m');
        $from = $month.'-01 00:00:00';
        $to = date('Y-m-t 23:59:59', strtotime($from));
        $base = fn () => AiUsageLog::query()->whereBetween('created_at', [$from, $to]);
        $rate = (float) PlatformSetting::get(AiGateway::USD_BRL, 5.5);

        return view('admin.ai', [
            'catalog' => AiCatalog::PROVIDERS, 'rows' => $rows, 'month' => $month, 'rate' => $rate,
            'on' => (bool) PlatformSetting::get(AiGateway::ON, true), 'primary' => PlatformSetting::get(AiGateway::PRIMARY), 'secondary' => PlatformSetting::get(AiGateway::SECONDARY),
            'cap' => (float) PlatformSetting::get(AiGateway::DAILY_CAP, 0), 'legacy' => PlatformSetting::get(AiGateway::PRIMARY) === null && (string) config('services.anthropic.key') !== '',
            'paused' => collect(array_keys(AiCatalog::PROVIDERS))->filter(fn ($c) => AiGateway::paused($c))->values()->all(),
            'byProvider' => $base()->selectRaw("provider, model, COUNT(*) calls, SUM(CASE WHEN status = 'ok' THEN 1 ELSE 0 END) ok, SUM(CASE WHEN status <> 'ok' THEN 1 ELSE 0 END) errors, SUM(input_tokens) tin, SUM(output_tokens) tout, SUM(cost_usd_micros) cost, SUM(CASE WHEN fallback THEN 1 ELSE 0 END) fb, AVG(ms) ms")
                ->groupBy('provider', 'model')->orderByDesc('calls')->get(),
            'byFeature' => $base()->selectRaw('feature, COUNT(*) calls, SUM(cost_usd_micros) cost')->groupBy('feature')->orderByDesc('calls')->get(),
            'byAccount' => $base()->whereNotNull('account_id')->selectRaw('account_id, COUNT(*) calls, SUM(input_tokens + output_tokens) tokens, SUM(cost_usd_micros) cost')
                ->groupBy('account_id')->orderByDesc('calls')->limit(20)->get(),
            'accounts' => app(TenantContext::class)->runAsSystem(fn () => Account::query()->pluck('name', 'id')),
            'failures' => AiUsageLog::query()->where('status', '<>', 'ok')->orderByDesc('id')->limit(30)->get(),
            'today' => AiUsageLog::query()->where('created_at', '>=', today())->selectRaw('COUNT(*) calls, SUM(cost_usd_micros) cost')->first(),
            // 1.1.10: quais clientes têm a IA liberada (plano com IA) — sem isso o WhatsApp responde só pelas regras
            'eligibility' => app(TenantContext::class)->runAsSystem(fn () => Account::query()->with('subscription.plan')->whereIn('status', ['active'])->orderBy('name')->limit(200)->get()
                ->map(fn ($a) => ['id' => $a->id, 'nome' => $a->name, 'plano' => $a->plan()?->name, 'ia' => $a->aiEnabled()])),
        ]);
    }

    /** Liga/desliga, chave (vazia = mantém), modelo e preços de UM fornecedor. */
    public function saveProvider(Request $request, string $code, AuditLogger $audit): RedirectResponse
    {
        abort_unless(AiCatalog::has($code), 404);
        $d = $request->validate(['enabled' => ['boolean'], 'api_key' => ['nullable', 'string', 'max:400'], 'remove_key' => ['nullable', 'boolean'],
            'model' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9._:\/-]+$/'], 'price_in' => ['nullable', 'numeric', 'min:0', 'max:1000'], 'price_out' => ['nullable', 'numeric', 'min:0', 'max:1000']],
            ['model.regex' => 'Nome de modelo inválido (use só letras, números, ponto, hífen, barra e dois-pontos).', 'api_key.max' => 'Chave muito longa.']);
        $p = AiProvider::query()->firstOrNew(['code' => $code]);
        $keyAction = 'mantida';
        $key = trim((string) ($d['api_key'] ?? ''));
        if ($request->boolean('remove_key')) {
            $p->api_key = null;
            $keyAction = 'removida';
        } elseif ($key !== '') {
            if (preg_match('/\s/', $key)) {
                return back()->with('error', 'A chave não pode ter espaços. Copie de novo do site do fornecedor.');
            }
            $p->api_key = $key;   // criptografada pelo cast "encrypted"
            $keyAction = 'substituída';
        }
        $p->fill(['enabled' => $request->boolean('enabled'), 'model' => ($d['model'] ?? '') ?: AiCatalog::get($code)['default_model'],
            'price_in_usd' => (float) ($d['price_in'] ?? 0), 'price_out_usd' => (float) ($d['price_out'] ?? 0)]);
        if ($keyAction !== 'mantida') {
            $p->last_test_ok = null;
            $p->last_test_info = null;
        }
        $p->save();
        Cache::forget('ai:pause:'.$code);
        $audit->log('ia.fornecedor', null, ['fornecedor' => $code, 'ativo' => $p->enabled, 'modelo' => $p->model, 'chave' => $keyAction]);

        return redirect()->to(route('admin.ai').'#f-'.$code)->with('ok', AiCatalog::name($code).': configuração salva (chave '.$keyAction.').'
            .($p->enabled && ! $p->keyOrNull() ? ' Atenção: ativo, mas sem chave cadastrada.' : ''));
    }

    /** IA ligada/desligada, fornecedor principal e secundário, cotação do dólar e teto diário opcional. */
    /**
     * 1.1.18 — chave geral da IA EXTERNA (APIs de terceiros). Desligada por padrão: o assistente responde só pelas regras,
     * nenhum dado sai para fornecedores de IA e os planos "com IA" deixam de ser oferecidos. A estrutura fica pronta.
     */
    public function external(Request $request, AuditLogger $audit): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']], ['password.current_password' => 'Senha incorreta.']);
        AiGateway::setExternal($request->boolean('externa'));
        $audit->log('ia.externa', null, ['ligada' => $request->boolean('externa')]);

        return back()->with('ok', $request->boolean('externa') ? 'IA externa liberada. Ela só é usada se também estiver ligada na configuração abaixo e houver chave cadastrada.' : 'IA externa desligada: o assistente responde só pelas regras do sistema.');
    }

    public function settings(Request $request, AuditLogger $audit): RedirectResponse
    {
        $codes = array_keys(AiCatalog::PROVIDERS);
        $d = $request->validate(['on' => ['boolean'], 'primary' => ['required', Rule::in($codes)], 'secondary' => ['nullable', Rule::in($codes)],
            'usd_brl' => ['required', 'numeric', 'min:1', 'max:50'], 'daily_cap' => ['nullable', 'numeric', 'min:0', 'max:100000']]);
        if (($d['secondary'] ?? null) === $d['primary']) {
            return back()->with('error', 'O fornecedor secundário precisa ser diferente do principal.');
        }
        PlatformSetting::put(AiGateway::ON, $request->boolean('on'));
        PlatformSetting::put(AiGateway::PRIMARY, $d['primary']);
        PlatformSetting::put(AiGateway::SECONDARY, ($d['secondary'] ?? null) ?: null);
        PlatformSetting::put(AiGateway::USD_BRL, (float) $d['usd_brl']);
        PlatformSetting::put(AiGateway::DAILY_CAP, (float) ($d['daily_cap'] ?? 0));
        $audit->log('ia.configuracao', null, ['ligada' => $request->boolean('on'), 'principal' => $d['primary'], 'secundario' => ($d['secondary'] ?? null) ?: null, 'teto_diario' => (float) ($d['daily_cap'] ?? 0)]);
        $warn = collect([$d['primary'], $d['secondary'] ?? null])->filter()->reject(fn ($c) => (bool) (app(AiGateway::class)->provider($c)['key'] ?? null))
            ->map(fn ($c) => AiCatalog::name($c))->implode(', ');

        return back()->with('ok', 'Configuração da IA salva.'.($warn ? ' Atenção: sem chave cadastrada em '.$warn.'.' : ''));
    }

    /**
     * Simulador (1.1.10): processa uma mensagem como se viesse do WhatsApp de um cliente — mesmo fluxo real (regras → IA →
     * lançamento/consulta) — e DESFAZ tudo no fim (transação revertida): nada é gravado para o cliente. Mostra se a IA foi
     * acionada, o motivo, tokens, custo e a resposta. O consumo de IA do teste é registrado como "simulador", sem cliente.
     */
    public function simulate(Request $request): RedirectResponse
    {
        $d = $request->validate(['account_id' => ['required', 'string', 'max:40'], 'texto' => ['required', 'string', 'max:500']]);
        $account = app(TenantContext::class)->runAsSystem(fn () => Account::query()->with('subscription.plan')->find($d['account_id']));
        if (! $account) {
            return back()->with('error', 'Cliente não encontrado.');
        }
        $admin = Membership::query()->withoutGlobalScopes()->where('account_id', $account->id)->where('role', 'admin')->where('status', 'active')->orderBy('created_at')->first();
        AiGateway::$trace = [];
        DB::beginTransaction();
        try {
            $r = app(Assistant::class)->handle([
                'account_id' => $account->id, 'key' => 'simulador:'.$request->user()->id.':'.$account->id, 'channel' => 'whatsapp', 'role' => 'admin', 'company_ids' => null,
                'default_company_id' => null, 'can_write' => $account->canWrite(), 'user_id' => $admin?->user_id,
            ], $d['texto']);
        } catch (\Throwable $e) {
            $r = ['reply' => 'Erro ao processar: '.class_basename($e), 'intent' => 'erro', 'entry_ids' => [], 'used_ai' => false, 'ai_reason' => 'erro'];
        } finally {
            DB::rollBack();   // nada fica gravado
        }
        foreach (AiGateway::$trace as $t) {
            AiUsageLog::query()->create(['account_id' => null, 'feature' => 'simulador'] + array_diff_key($t, ['feature' => 1]));
        }
        $sim = ['cliente' => $account->name, 'texto' => $d['texto'], 'resposta' => $r['reply'], 'intencao' => $r['intent'], 'ia' => (bool) $r['used_ai'],
            'motivo' => $r['ai_reason'] ?? null, 'lancamentos' => count($r['entry_ids'] ?? []), 'plano_com_ia' => $account->aiEnabled(), 'chamadas' => AiGateway::$trace];

        return redirect()->to(route('admin.ai').'#simulador')->with('sim', $sim)->withInput();
    }

    public function test(string $code, AiGateway $gateway): RedirectResponse
    {
        abort_unless(AiCatalog::has($code), 404);
        $r = $gateway->test($code);

        return redirect()->to(route('admin.ai').'#f-'.$code)->with($r['ok'] ? 'ok' : 'error', AiCatalog::name($code).' — '.$r['info']);
    }
}
