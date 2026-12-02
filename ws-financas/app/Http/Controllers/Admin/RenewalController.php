<?php

namespace App\Http\Controllers\Admin;

use App\Core\Audit\AuditLogger;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\NotificationLog;
use App\Models\PlatformSetting;
use App\Services\Billing\RenewalReminders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 1.1.15 — Lembretes de renovação (proprietário): ligar/desligar, dias de antecedência, horário, modelo aprovado
 * da Meta e histórico de envios, falhas, cancelamentos (pagamento confirmado) e motivos de não envio.
 */
class RenewalController extends Controller
{
    public function index(Request $request, TenantContext $ctx): View
    {
        $status = (string) $request->query('status', '');
        $logs = NotificationLog::withoutGlobalScopes()->where('kind', RenewalReminders::KIND)
            ->when(in_array($status, ['enviado', 'falha', 'cancelado', 'ignorado', 'pendente'], true), fn ($q) => $q->where('status', $status))
            ->orderByDesc('updated_at')->limit(200)->get();
        $counts = NotificationLog::withoutGlobalScopes()->where('kind', RenewalReminders::KIND)->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status');

        return view('admin.renewals', [
            'cfg' => RenewalReminders::config(), 'logs' => $logs, 'counts' => $counts, 'status' => $status,
            'accounts' => $ctx->runAsSystem(fn () => Account::query()->whereIn('id', $logs->pluck('account_id')->unique())->pluck('name', 'id')),
            'example' => RenewalReminders::text(['plano' => 'Profissional', 'vencimento' => '15/12/2026', 'dias' => '2 dias', 'valor' => 'R$ 99,90', 'link' => 'https://www.asaas.com/i/…']),
        ]);
    }

    public function settings(Request $request, AuditLogger $audit): RedirectResponse
    {
        $d = $request->validate([
            'ativo' => ['boolean'],
            'dias' => ['required', 'string', 'max:40', 'regex:/^\s*\d{1,2}(\s*,\s*\d{1,2})*\s*$/'],
            'hora' => ['required', 'integer', 'min:6', 'max:20'],
            'modelo' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9_]*$/'],
            'idioma' => ['nullable', 'string', 'max:10', 'regex:/^[a-z]{2}(_[A-Z]{2})?$/'],
            'silencio_apos_pagamento' => ['required', 'integer', 'min:0', 'max:31'],
        ], ['dias.regex' => 'Informe os dias separados por vírgula (ex.: 30, 15, 2, 1).', 'modelo.regex' => 'Nome do modelo como cadastrado na Meta: letras minúsculas, números e _.']);
        $dias = array_values(array_unique(array_filter(array_map('intval', explode(',', $d['dias'])), fn ($n) => $n >= 1 && $n <= 60)));
        if (! $dias) {
            return back()->with('error', 'Informe ao menos um dia entre 1 e 60.');
        }
        rsort($dias);
        $cfg = ['ativo' => $request->boolean('ativo'), 'dias' => $dias, 'hora' => (int) $d['hora'], 'modelo' => (string) ($d['modelo'] ?? ''),
            'idioma' => (string) (($d['idioma'] ?? '') ?: 'pt_BR'), 'silencio_apos_pagamento' => (int) $d['silencio_apos_pagamento']];
        PlatformSetting::put(RenewalReminders::SETTING, $cfg);
        $audit->log('renovacao.configuracao', null, $cfg);

        return back()->with('ok', 'Configuração dos lembretes de renovação salva.');
    }

    public function runNow(TenantContext $ctx, AuditLogger $audit): RedirectResponse
    {
        $r = $ctx->runAsSystem(fn () => app(RenewalReminders::class)->run());
        $audit->log('renovacao.executar', null, $r);

        return back()->with('ok', ! empty($r['desativado']) ? 'Os lembretes estão desativados.' :
            "Verificação concluída: {$r['enviados']} enviado(s), {$r['falhas']} falha(s), {$r['ignorados']} não enviado(s) (ver motivo no histórico).");
    }
}
