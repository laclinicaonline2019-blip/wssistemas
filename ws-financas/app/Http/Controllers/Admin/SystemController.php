<?php

namespace App\Http\Controllers\Admin;

use App\Core\Audit\AuditAnchor;
use App\Core\Audit\AuditLogger;
use App\Core\Audit\ChainVerifier;
use App\Core\Security\SecretGuard;
use App\Core\Validation\Document;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PlatformSetting;
use App\Models\WhatsappMessage;
use App\Services\Ai\AiGateway;
use App\Services\BackupService;
use App\Services\Health;
use App\Services\MailDelivery;
use App\Services\WhatsApp\OfficialNumber;
use App\Services\WhatsApp\ProactiveMessenger;
use App\Services\WhatsApp\WebhookDiagnostics;
use App\Services\WhatsApp\WhatsAppClient;
use App\Support\Legal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Saúde do sistema, backups e políticas (teste grátis, carência, retenção). */
class SystemController extends Controller
{
    public function index(BackupService $backups, Health $health): View
    {
        $files = collect(glob($backups->dir().'/*.wsfbak') ?: [])->sortDesc()->map(fn ($f) => ['name' => basename($f), 'size' => filesize($f), 'at' => filemtime($f)])->values();

        $migrator = app('migrator');
        $pending = array_values(array_diff(array_keys($migrator->getMigrationFiles([database_path('migrations')])), $migrator->getRepository()->getRan()));

        $verifier = app(ChainVerifier::class);

        return view('admin.system', ['checks' => $health->checks(), 'files' => $files, 'pending' => $pending, 'version' => config('app.version'),
            'audit' => ['report' => $verifier->latestReport(), 'pending' => $verifier->pendingState(), 'head' => AuditLogger::headAvailable() ? DB::table('audit_chain_head')->where('id', 1)->first() : null,
                'anchor' => app(AuditAnchor::class)->latestValid(), 'hasKey' => (string) config('wsf.security.audit_hmac_key') !== '', 'total' => AuditLog::query()->count()],
            'company' => Legal::all(), 'companyComplete' => Legal::complete(),
            'templates' => (array) (PlatformSetting::get(ProactiveMessenger::TEMPLATES_KEY, []) ?? []),
            'configCached' => app()->configurationIsCached(), 'aiExternal' => AiGateway::externalEnabled(),
            'settings' => ['trial_days' => config('wsf.billing.trial_days'), 'grace_days' => config('wsf.billing.grace_days'), 'retention' => config('wsf.lgpd.retention_days_after_cancel')],
            'mail' => ['config' => self::mailReport(), 'last' => Cache::get(MailDelivery::LAST_KEY)],
            'wa' => ['config' => app(WhatsAppClient::class)->configReport(), 'events' => WebhookDiagnostics::recent(40),
                'webhook' => rtrim((string) config('app.url'), '/').'/webhooks/whatsapp',
                'official' => OfficialNumber::get(),
                'last' => WhatsappMessage::query()->orderByDesc('created_at')->orderByDesc('id')->limit(15)->get(['created_at', 'direction', 'status', 'intent'])]]);
    }

    /** Verificação da cadeia em lotes (retoma de onde parou; limite de tempo por clique). */
    public function auditVerify(Request $request, ChainVerifier $verifier): RedirectResponse
    {
        @set_time_limit(120);
        $r = $verifier->run(null, null, true, true, $request->user()->id);
        if (! $r['done']) {
            return back()->with('ok', 'Verificação em andamento: '.$r['checked'].' de '.$r['total'].' registros. Clique em "Continuar verificação".');
        }
        $compat = count($r['compat']);

        return back()->with($r['ok'] ? 'ok' : 'error', $r['ok']
            ? 'Auditoria íntegra: '.$r['checked'].' registros'.($compat ? ' ('.$compat.' por compatibilidade com o formato v1, detalhados no relatório)' : '').'.'
            : 'Auditoria com problemas: '.collect($r['problems'])->map(fn ($p) => '#'.$p['id'].' '.(ChainVerifier::LABELS[$p['status']] ?? $p['status']))->take(10)->implode('; ').'.');
    }

    /** Ativa o formato v2 — irreversível. Exige senha (a área do proprietário já exige 2FA). */
    public function auditActivate(Request $request, AuditLogger $audit): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password'], 'confirm' => ['required', 'in:ATIVAR V2']],
            ['password.current_password' => 'Senha incorreta.', 'confirm.in' => 'Digite ATIVAR V2 para confirmar.']);
        $audit->activateV2($request->user()->id);

        return back()->with('ok', 'Formato v2 ativado. A partir de agora todos os registros de auditoria usam o formato v2.');
    }

    public function auditAnchorCheck(Request $request, AuditAnchor $anchors): RedirectResponse
    {
        $request->validate(['ancora' => ['required', 'string', 'max:5000']]);
        $text = (string) $request->input('ancora');
        if (preg_match('/-----BEGIN WSF ANCORA-----\s*(.+?)\s*-----END WSF ANCORA-----/s', $text, $m)) {
            $text = $m[1];
        }
        $r = $anchors->checkExternal($text);

        return back()->with($r['valid_signature'] && $r['present'] && $r['total_ok'] ? 'ok' : 'error', $r['message']);
    }

    public function auditAnchorNow(AuditAnchor $anchors): RedirectResponse
    {
        $r = $anchors->create();

        return back()->with('ok', 'Âncora gerada (registro #'.$r['anchor']['last_id'].')'.($r['emailed'] ? ' e enviada para '.implode(', ', $r['emailed']) : '').'.');
    }

    /** Envia um e-mail de teste ao proprietário logado (valida o SMTP sem terminal). */
    public function mailTest(Request $request, MailDelivery $mail): RedirectResponse
    {
        $r = $mail->sendTest($request->user()->email);

        return back()->with($r['ok'] ? 'ok' : 'error', $r['ok']
            ? 'E-mail de teste enviado para '.$request->user()->email.' em '.$r['ms'].' ms. Confira a caixa de entrada (e o spam).'
            : 'Falha no envio: '.$r['erro'].' — '.$r['dica']);
    }

    /** Configuração de e-mail conferida, sem revelar a senha. @return list<array{item:string, ok:bool, info:string}> */
    public static function mailReport(): array
    {
        $c = config('mail.mailers.smtp');
        $mailer = (string) config('mail.default');
        $user = (string) ($c['username'] ?? '');
        $from = (string) config('mail.from.address');
        $pw = (string) ($c['password'] ?? '');
        $scheme = (string) ($c['scheme'] ?? '');
        $port = (int) ($c['port'] ?? 0);
        $comboOk = ($port === 465 && in_array($scheme, ['smtps', ''], true)) || (in_array($port, [587, 25, 2525], true) && in_array($scheme, ['smtp', ''], true));

        return [
            ['item' => 'Envio (MAIL_MAILER)', 'ok' => $mailer === 'smtp', 'info' => $mailer === 'smtp' ? 'smtp' : $mailer.' — e-mails NÃO saem do servidor'],
            ['item' => 'Servidor (MAIL_HOST / MAIL_PORT / MAIL_SCHEME)', 'ok' => ($c['host'] ?? '') !== '' && $comboOk, 'info' => ($c['host'] ?? '—').' · porta '.$port.' · '.($scheme ?: 'automático')
                .($comboOk ? '' : ' — use 465 com smtps, ou 587 com smtp')],
            ['item' => 'Usuário (MAIL_USERNAME)', 'ok' => filter_var($user, FILTER_VALIDATE_EMAIL) !== false, 'info' => $user === '' ? 'vazio' : $user],
            ['item' => 'Senha (MAIL_PASSWORD)', 'ok' => $pw !== '' && $pw === trim($pw), 'info' => $pw === '' ? 'vazia' : strlen($pw).' caracteres'.($pw === trim($pw) ? '' : ', com espaço nas pontas')
                .(preg_match('/[\s#$"\'\\\\]/', $pw) ? ' — contém caractere especial: no .env use aspas simples' : '')],
            ['item' => 'Remetente (MAIL_FROM_ADDRESS)', 'ok' => $from !== '' && strcasecmp($from, $user) === 0, 'info' => $from === '' ? 'vazio' : $from.(strcasecmp($from, $user) === 0 ? '' : ' — deve ser igual ao usuário')],
            ['item' => 'Nomes exibidos no e-mail (APP_NAME, MAIL_FROM_NAME, WSF_BRAND_NAME)', 'ok' => SecretGuard::issues() === [],
                'info' => SecretGuard::issues() === [] ? 'sem credenciais · remetente: '.config('mail.from.name')
                    : 'CREDENCIAL ENCONTRADA — '.implode('; ', SecretGuard::issues()).'. O sistema está usando "'.SecretGuard::SAFE_NAME.'" no lugar; corrija o .env e troque a senha exposta.'],
            ['item' => 'Tempo limite (MAIL_TIMEOUT)', 'ok' => (int) ($c['timeout'] ?? 0) > 0 && (int) $c['timeout'] <= 25, 'info' => ((int) ($c['timeout'] ?? 0)).' s'],
        ];
    }

    public function backup(BackupService $backups): RedirectResponse
    {
        $r = $backups->create();
        $v = $backups->verify($r['file']);

        return back()->with($v['ok'] ? 'ok' : 'error', $v['ok'] ? 'Backup gerado e restauração testada com sucesso ('.basename($r['file']).').' : 'Backup gerado, mas o teste de restauração falhou: '.implode('; ', $v['problems']));
    }

    /** Após uma atualização manual pelo Gerenciador de Arquivos: aplica migrações pendentes (sem terminal), com backup antes. */
    public function migrate(Request $request, BackupService $backups, AuditLogger $audit): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']], ['password.current_password' => 'Senha incorreta.']);
        @set_time_limit(300);
        $b = $backups->create();
        Artisan::call('down', ['--retry' => 60]);
        try {
            Artisan::call('migrate', ['--force' => true]);
            $out = trim(Artisan::output());
            foreach (['config:clear', 'route:clear', 'view:clear'] as $c) {
                Artisan::call($c);
            }
        } finally {
            Artisan::call('up');
        }
        $audit->log('plataforma.migrar', null, ['backup' => basename($b['file']), 'saida' => mb_substr($out, 0, 500)]);

        return back()->with('ok', 'Migrações aplicadas (backup '.basename($b['file']).' feito antes).');
    }

    /** Número oficial do WhatsApp (um para todos os clientes), desta instalação — homologação e produção têm o seu. */
    public function whatsappNumber(Request $request, AuditLogger $audit): RedirectResponse
    {
        $request->validate(['numero' => ['nullable', 'string', 'max:30']], ['numero.max' => 'Número muito longo.']);
        $raw = trim((string) $request->input('numero', ''));
        if ($request->input('acao') === 'remover' || $raw === '') {
            OfficialNumber::save(null);
            $audit->log('plataforma.whatsapp_oficial', null, ['numero' => null]);
            $now = OfficialNumber::get();

            return back()->with('ok', 'Número oficial removido do painel.'.($now ? ' Em uso agora o do .env: '.$now['display'].'.' : ' Os clientes verão o aviso de número não configurado.'));
        }
        $digits = OfficialNumber::normalize($raw);
        if (! $digits) {
            return back()->withInput()->with('error', 'Número inválido. Informe com DDI e DDD, ex.: +55 (11) 98765-4321.');
        }
        OfficialNumber::save($digits);
        $audit->log('plataforma.whatsapp_oficial', null, ['numero' => OfficialNumber::format($digits)]);

        return back()->with('ok', 'Número oficial do WhatsApp salvo: '.OfficialNumber::format($digits).'. Já aparece para os clientes.');
    }

    /** 1.1.18 — dados oficiais da empresa responsável (aparecem nos termos, na política, no suporte e no site). */
    public function company(Request $request, AuditLogger $audit): RedirectResponse
    {
        $rules = [];
        foreach (array_keys(Legal::FIELDS) as $f) {
            $rules[$f] = ['nullable', 'string', 'max:250'];
        }
        $rules['email_suporte'][] = 'email';
        $rules['encarregado_email'][] = 'email';
        $rules['cnpj'][] = new Document;
        $d = $request->validate($rules);
        Legal::save($d);
        $audit->log('plataforma.dados_empresa', null, ['campos' => array_keys(array_filter($d))]);

        return back()->with('ok', 'Dados da empresa salvos. Termos, política e suporte já mostram os novos dados.');
    }

    /** 1.1.18 — modelos (templates) aprovados na Meta para mensagens automáticas fora da janela de 24 h. */
    public function templates(Request $request, AuditLogger $audit): RedirectResponse
    {
        $rules = [];
        foreach (array_keys(ProactiveMessenger::PURPOSES) as $p) {
            $rules["tpl.$p.nome"] = ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9_]*$/'];
            $rules["tpl.$p.idioma"] = ['nullable', 'string', 'max:10', 'regex:/^[a-z]{2}(_[A-Z]{2})?$/'];
        }
        $d = $request->validate($rules, ['regex' => 'Use o nome do modelo exatamente como aprovado na Meta (minúsculas, números e _).']);
        $out = [];
        foreach ((array) ($d['tpl'] ?? []) as $p => $row) {
            if (! empty($row['nome'])) {
                $out[$p] = ['nome' => $row['nome'], 'idioma' => $row['idioma'] ?: 'pt_BR'];
            }
        }
        PlatformSetting::put(ProactiveMessenger::TEMPLATES_KEY, $out);
        $audit->log('plataforma.whatsapp_modelos', null, ['modelos' => array_map(fn ($r) => $r['nome'], $out)]);

        return back()->with('ok', 'Modelos de mensagem salvos.');
    }

    /** 1.1.18 — recarrega o .env (config:clear) quando a configuração está em cache. Não altera o .env. */
    public function reloadConfig(Request $request, AuditLogger $audit): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']], ['password.current_password' => 'Senha incorreta.']);
        Artisan::call('config:clear');
        $audit->log('plataforma.recarregar_configuracao', null, []);

        return back()->with('ok', 'Configurações recarregadas a partir do .env (o arquivo não foi alterado).');
    }

    public function settings(Request $request, AuditLogger $audit): RedirectResponse
    {
        $d = $request->validate(['trial_days' => ['required', 'integer', 'min:0', 'max:90'], 'grace_days' => ['required', 'integer', 'min:0', 'max:60'], 'retention' => ['required', 'integer', 'min:30', 'max:3650']]);
        PlatformSetting::put('billing.trial_days', (int) $d['trial_days']);
        PlatformSetting::put('billing.grace_days', (int) $d['grace_days']);
        PlatformSetting::put('lgpd.retention_days_after_cancel', (int) $d['retention']);
        $audit->log('plataforma.configuracoes', null, $d);

        return back()->with('ok', 'Configurações salvas.');
    }
}
