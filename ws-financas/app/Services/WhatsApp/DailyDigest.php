<?php

namespace App\Services\WhatsApp;

use App\Core\Support\Money;
use App\Models\Account;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Entry;
use App\Models\NotificationLog;
use App\Models\WhatsappContact;
use App\Services\Planning\Alerts;
use App\Services\Reports\ReportDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;

/**
 * 1.1.15 — "Avisos do dia": alertas do planejamento, contas a pagar do dia e relatórios automáticos NÃO são mais
 * disparados por iniciativa do sistema. Ficam guardados e seguem junto com a resposta à PRIMEIRA pergunta ou ao
 * PRIMEIRO lançamento do dia do cliente (dentro da conversa que ele abriu — nunca como mensagem espontânea).
 *
 *  - respeita as mesmas autorizações de antes: lembretes/alertas só para números com "Aceita lembretes" e permissão de
 *    ver a entidade inteira; relatórios só para quem escolheu receber pelo WhatsApp;
 *  - cada aviso sai uma única vez por número (mesma chave de repetição dos alertas, com o canal "resumo");
 *  - envio que falha volta a ser tentado na próxima interação.
 */
class DailyDigest
{
    /** Intenções que contam como "pergunta" ou "lançamento" (saudação, ajuda e respostas soltas não disparam). */
    private const SKIP = ['ajuda', 'desconhecido', 'nao', 'sim', 'escolha'];

    public function __construct(private readonly Alerts $alerts, private readonly ReportDispatcher $reports) {}

    public static function eligible(array $result): bool
    {
        if (! empty($result['pending'])) {
            return false;   // o assistente fez uma pergunta: os avisos esperam a conversa se resolver
        }
        if (in_array($result['intent'] ?? 'desconhecido', ['sim', 'escolha'], true)) {
            return ! empty($result['entry_ids']);   // "sim"/número que confirmou um lançamento conta como lançamento
        }

        return ! in_array($result['intent'] ?? 'desconhecido', self::SKIP, true);
    }

    /**
     * Mensagens a mandar agora (já registradas como em envio) e a função que confirma o resultado de cada uma.
     *
     * @return list<array{text:string, done:callable(bool):void}>
     */
    public function collect(Account $account, WhatsappContact $contact, CarbonImmutable $now): array
    {
        $today = $now->startOfDay();
        $out = [];
        $lines = [];
        $logs = [];

        if ($contact->reminders_opt_in) {
            foreach (Company::query()->where('active', true)->orderBy('name')->get() as $company) {
                if (! $this->alerts->isRecipient($account->id, $company, $contact)) {
                    continue;
                }
                $items = $this->alerts->collect($company, CompanySetting::planningFor($company->id), $today);
                // contas a pagar do dia (antes: lembrete diário separado) — sempre para quem aceita lembretes
                $key = 'hoje:'.$company->id.':'.$today->toDateString();
                if (! collect($items)->contains('key', $key)) {
                    $due = Entry::query()->where('company_id', $company->id)->where('type', 'despesa')->where('paid', false)->where('due_date', $today->toDateString())->get();
                    if ($due->isNotEmpty()) {
                        array_unshift($items, ['kind' => 'vencimento', 'key' => $key, 'title' => 'Contas a pagar hoje',
                            'text' => $due->count().' conta(s) vencem hoje: '.Money::brl((int) $due->sum('amount_cents')).' ('.$due->take(5)->pluck('description')->implode(', ').') — '.$company->name.'.']);
                    }
                }
                foreach ($items as $a) {
                    $log = $this->claim($company, $contact, $a);
                    if ($log) {
                        $logs[] = $log;
                        $lines[] = '🔔 *'.$a['title']."*\n".$a['text'];
                    }
                }
            }
        }
        if ($lines) {
            $out[] = ['purpose' => 'lembrete', 'text' => '📌 *Avisos do dia* — '.$today->format('d/m')."\n\n".implode("\n\n", $lines),
                // 1.1.18: null = não saiu agora (fora da janela/sem modelo) — libera a reserva para a próxima oportunidade
                'done' => function (?bool $ok) use ($logs) {
                    foreach ($logs as $log) {
                        if ($ok === null) {
                            $log->attempts ? $log->update(['status' => 'falha']) : $log->delete();

                            continue;
                        }
                        $log->update(['status' => $ok ? 'enviado' : 'falha', 'attempts' => $log->attempts + 1, 'sent_at' => $ok ? now() : null, 'error' => $ok ? null : 'falha no envio']);
                    }
                }];
        }
        foreach ($this->reports->pendingFor($contact, $today) as [$run, $text]) {
            $out[] = ['purpose' => 'relatorio', 'text' => $text, 'done' => fn (?bool $ok) => $ok === null ? null : $run->update(['status' => $ok ? 'enviado' : 'aguardando', 'detail' => $ok ? 'whatsapp (junto com a resposta do cliente)' : 'falha no envio; nova tentativa na próxima interação'])];
        }

        return $out;
    }

    /**
     * 1.1.18 — envio AUTOMÁTICO dos avisos (lembretes de contas, vencimentos, alertas e relatórios que esperam) para o
     * número que autorizou expressamente. Tudo passa pelo ProactiveMessenger (1ª mensagem do cliente, autorização,
     * janela de 24 h ou modelo aprovado). O que não puder sair agora continua esperando a próxima conversa.
     *
     * @return array{enviados:int, aguardando:int, bloqueados:int, falhas:int}
     */
    public function push(Account $account, WhatsappContact $contact, CarbonImmutable $now): array
    {
        $stats = ['enviados' => 0, 'aguardando' => 0, 'bloqueados' => 0, 'falhas' => 0];
        $messenger = app(ProactiveMessenger::class);
        if ($messenger->refusal($contact, $account, 'lembrete') !== null) {
            $stats['bloqueados']++;

            return $stats;
        }
        foreach ($this->collect($account, $contact, $now) as $item) {
            $r = $messenger->send($contact, $account, $item['purpose'] ?? 'lembrete', $item['text']);
            ($item['done'])(match ($r['status']) {
                'enviado' => true, 'falhou' => false, default => null
            });
            $stats[match ($r['status']) {
                'enviado' => 'enviados', 'falhou' => 'falhas', 'bloqueado' => 'bloqueados', default => 'aguardando'
            }]++;
        }

        return $stats;
    }

    /** Reserva o aviso para este número (uma vez); falha anterior é tentada de novo. */
    private function claim(Company $company, WhatsappContact $contact, array $a): ?NotificationLog
    {
        // limite já avisado na resposta a um lançamento (mesma chave sem o número) não é repetido
        if (str_starts_with($a['key'], 'orc:') && NotificationLog::query()->where('dedupe_key', $a['key'])->exists()) {
            return null;
        }
        $key = mb_substr($a['key'].':'.$contact->id, 0, 160);
        $log = NotificationLog::query()->where('dedupe_key', $key)->first();
        if ($log) {
            return $log->status === 'falha' && $log->attempts < Alerts::MAX_ATTEMPTS ? $log : null;
        }
        try {
            return NotificationLog::query()->create(['company_id' => $company->id, 'kind' => $a['kind'], 'dedupe_key' => $key, 'channel' => 'resumo', 'status' => 'pendente',
                'attempts' => 0, 'detail' => mb_substr($a['title'], 0, 250)]);
        } catch (QueryException) {
            return null;   // outra mensagem simultânea já reservou
        }
    }
}
