@php
    $user = auth()->user();
    $ctx = app(\App\Core\Tenancy\TenantContext::class);
    $isPlatform = $user->is_super_admin;
    $can = fn (string $p) => ! $isPlatform && $user->hasPermission($p);
    // $nav('rota', 'padrão-ativo', 'ícone', 'rótulo', visível)
    $nav = function (string $route, string|array $pattern, string $icon, string $label, bool $visible = true) {
        if (! $visible) return '';
        $active = request()->routeIs(...(array) $pattern);
        return '<li><a'.($active ? ' class="is-active" aria-current="page"' : '').' href="'.route($route).'"><svg><use href="#i-'.$icon.'"/></svg>'.e($label).'</a></li>';
    };
    $soon = fn (string $icon, string $label, string $phase) => '<li><a class="is-disabled" aria-disabled="true"><svg><use href="#i-'.$icon.'"/></svg>'.e($label).'<span class="soon">'.e($phase).'</span></a></li>';
@endphp
<!doctype html>
<html lang="pt-BR">
<head>@include('partials.head')</head>
<body>
@include('partials.icons')
<div class="app">
    <aside class="sidebar" aria-label="Navegação principal">
        <div class="sidebar__brand">
            <img class="icon" src="{{ asset('assets/img/icon-64.png') }}" alt="" width="36" height="36">
            <img class="wordmark" src="{{ asset('assets/img/wordmark-light.webp') }}" alt="{{ config('wsfacilitsaude.brand.name') }}" width="159" height="18">
        </div>

        @if ($isPlatform)
            <div class="sidebar__section">Plataforma</div>
            <ul class="nav">
                {!! $nav('platform.dashboard', 'platform.dashboard', 'chart', 'Visão geral') !!}
                {!! $nav('platform.companies.index', 'platform.companies.*', 'building', 'Empresas') !!}
                {!! $nav('platform.plans.index', 'platform.plans.*', 'layers', 'Planos SaaS') !!}
                {!! $nav('platform.billing.index', 'platform.billing.*', 'cash', 'Assinaturas e faturas') !!}
                {!! $nav('platform.readiness', 'platform.readiness', 'shield', 'Prontidão (produção)') !!}
                {!! $nav('platform.backups.index', 'platform.backups.*', 'file', 'Backups') !!}
                {!! $nav('platform.catalog.index', 'platform.catalog.*', 'file', 'Bases clínicas') !!}
                {!! $nav('platform.tutorials.index', 'platform.tutorials.*', 'play', 'Tutoriais em vídeo') !!}
            </ul>
        @else
            <div class="sidebar__section">Clínica</div>
            <ul class="nav">
                {!! $nav('home', 'home', 'home', 'Dashboard', $can('dashboard.visualizar')) !!}
                {!! $nav('patients.index', 'patients.*', 'patient', 'Pacientes', $can('paciente.visualizar')) !!}
                {!! $nav('agenda.index', ['agenda.index', 'agenda.create', 'agenda.show'], 'calendar', 'Agenda', $can('agenda.visualizar')) !!}
                {!! $nav('queue.index', 'queue.*', 'list', 'Fila e senhas', $can('fila.visualizar')) !!}
                {!! $nav('doctors.index', 'doctors.*', 'stethoscope', 'Médicos', $can('medico.visualizar')) !!}
                {!! $nav('specialties.index', 'specialties.*', 'tag', 'Especialidades', $can('medico.visualizar')) !!}
                {!! $nav('workspace', ['workspace', 'encounters.*'], 'heart', 'Atendimento', $can('prontuario.editar')) !!}
                {!! $nav('triage.index', 'triage.*', 'activity', 'Triagem', $can('triagem.registrar')) !!}
                {!! $nav('documents.index', ['documents.*'], 'file', 'Documentos', $can('receita.imprimir') || $can('atestado.imprimir') || $can('documento.visualizar') || $can('exame.solicitar') || $can('prontuario.visualizar')) !!}
                {!! $nav('cash.index', 'cash.index', 'cash', 'Caixa', $can('caixa.operar')) !!}
                {!! $nav($can('financeiro.visualizar') || $can('relatorio.financeiro') ? 'finance.overview' : 'receivables.index', ['finance.*', 'receivables.*', 'payables.*', 'cash.sessions', 'cash.show', 'charges.*', 'splits.*'], 'chart', 'Financeiro', $can('financeiro.visualizar') || $can('relatorio.financeiro')) !!}
                {!! $nav('bank.index', 'bank.*', 'cash', 'Conciliação bancária', $can('financeiro.conciliar')) !!}
                {!! $nav('reports.index', ['reports.*', 'closings.index', 'closings.preview', 'closings.show'], 'chart', 'Relatórios', $can('relatorio.operacional') || $can('relatorio.financeiro') || $can('relatorio.clinico') || $can('financeiro.fechamento')) !!}
                {!! $nav('closings.mine', 'closings.mine', 'file', 'Meus fechamentos', app(\App\Core\Tenancy\TenantContext::class)->companyIdOrNull() !== null && \App\Modules\Doctors\Models\Doctor::query()->where('user_id', auth()->id())->exists()) !!}
                {!! $nav($can('convenio.faturar') ? 'guides.index' : ($can('convenio.autorizar') ? 'authorizations.index' : 'insurers.index'), ['insurers.*', 'procedures.*', 'authorizations.*', 'guides.*', 'batches.*'], 'shield', 'Convênios', $can('convenio.visualizar') || $can('convenio.gerenciar') || $can('convenio.autorizar') || $can('convenio.faturar')) !!}
                {!! $nav('messaging.inbox', ['messaging.inbox', 'messaging.threads.*'], 'chat', 'Conversas WhatsApp', $can('ia.conversas')) !!}
                {!! $nav('ai.media.index', 'ai.media.*', 'file', 'Documentos recebidos', $can('ia.conversas')) !!}
                {!! $nav('ai.settings', 'ai.settings', 'activity', 'Atendimento IA', $can('ia.configurar')) !!}
                {!! $nav('help.index', 'help.*', 'play', 'Ajuda e tutoriais', ! $isPlatform) !!}
            </ul>
            @php
                $adminNav = implode('', [
                    $nav('branches.index', 'branches.*', 'building', 'Filiais', $can('filial.visualizar')),
                    $nav('rooms.index', 'rooms.*', 'layers', 'Salas', $can('agenda.configurar')),
                    $nav('agenda.holidays', 'agenda.holidays', 'calendar', 'Feriados e bloqueios', $can('agenda.configurar')),
                    $nav('medications.index', 'medications.*', 'tag', 'Medicamentos', $can('medicamento.gerenciar')),
                    $nav('users.index', 'users.*', 'users', 'Usuários', $can('usuario.visualizar')),
                    $nav('roles.index', 'roles.*', 'shield', 'Perfis de acesso', $can('perfil.visualizar')),
                    $nav('audit.index', 'audit.*', 'list', 'Auditoria', $can('auditoria.visualizar')),
                    $nav('security.index', 'security.*', 'lock', 'Segurança', $can('auditoria.visualizar')),
                    $nav('gateways.index', 'gateways.*', 'cash', 'Pagamentos online', $can('integracao.gerenciar')),
                    $nav('messaging.settings', 'messaging.settings', 'chat', 'WhatsApp e mensagens', $can('integracao.gerenciar')),
                    $nav('company.edit', 'company.*', 'settings', 'Configurações', $can('empresa.visualizar')),
                    $nav('billing.index', 'billing.*', 'cash', 'Assinatura', $can('assinatura.gerenciar'))
                ]);
            @endphp
            @if ($adminNav !== '')
                <div class="sidebar__section">Administração</div>
                <ul class="nav">{!! $adminNav !!}</ul>
            @endif
        @endif

        <div class="sidebar__footer">
            {{ config('wsfacilitsaude.brand.name') }} · v{{ config('app.version', '1.3.0') }}<br>
            Ambiente: {{ config('wsfacilitsaude.stage') }}
        </div>
    </aside>

    <div class="main">
        <header class="topbar">
            <button class="btn btn-ghost btn-sm topbar__toggle" type="button" data-nav-toggle aria-label="Abrir menu"><svg><use href="#i-menu"/></svg></button>

            @if (! $isPlatform && $ctx->hasCompany())
                @php
                    $branches = \App\Modules\Organization\Models\Branch::query()->active()->accessible($ctx->allowedBranchIds())->orderByDesc('is_headquarters')->orderBy('name')->get(['id', 'name']);
                @endphp
                <form method="post" action="{{ route('context.branch') }}" class="row">
                    @csrf
                    <label class="sr-only" for="ctx-branch">Filial de trabalho</label>
                    <select id="ctx-branch" name="branch_id" class="input input-branch" data-autosubmit>
                        @if ($ctx->allowedBranchIds() === null)
                            <option value="">Todas as filiais (consolidado)</option>
                        @endif
                        @foreach ($branches as $b)
                            <option value="{{ $b->id }}" @selected($ctx->branchId() === $b->id)>{{ $b->name }}</option>
                        @endforeach
                    </select>
                </form>
            @elseif ($isPlatform)
                <span class="badge badge-primary">Super Admin</span>
            @endif

            @if (! $isPlatform && $ctx->hasCompany())
                <form method="get" action="{{ route('search') }}" class="topbar__search" role="search">
                    <label class="sr-only" for="global-q">Buscar</label>
                    <input id="global-q" name="q" class="input" type="search" placeholder="Buscar paciente, CPF, telefone, médico…" value="{{ request()->routeIs('search') ? request('q') : '' }}" autocomplete="off">
                </form>
            @endif

            <div class="topbar__spacer"></div>

            @if (! $isPlatform && $ctx->hasCompany() && ! request()->routeIs('help.*'))
                @php $helpScreen = \App\Modules\Help\Http\Controllers\HelpWebController::screenFor(request()->route()?->getName()); @endphp
                <a class="btn btn-ghost btn-sm" href="{{ route('help.index', array_filter(['tela' => $helpScreen])) }}" title="Vídeos de ajuda desta tela"><svg><use href="#i-play"/></svg><span class="hide-sm">Ajuda</span></a>
            @endif

            @if (! $isPlatform && $ctx->hasCompany())
                @php $unread = \App\Modules\Messaging\Models\StaffNotification::query()->visibleTo($user, $ctx->allowedBranchIds())->unreadBy($user)->where('created_at', '>=', now()->subDays(30))->count(); @endphp
                <a class="btn btn-ghost btn-sm bell" href="{{ route('notifications.index') }}" aria-label="Notificações{{ $unread ? ': '.$unread.' novas' : '' }}"><svg><use href="#i-activity"/></svg>@if ($unread)<span class="count">{{ $unread > 99 ? '99+' : $unread }}</span>@endif</a>
            @endif

            @if (config('wsfacilitsaude.stage') !== 'production')
                <span class="stage-ribbon hide-sm" title="Dados e integrações deste ambiente não são de produção">{{ config('wsfacilitsaude.stage') }}</span>
            @endif

            <div class="dropdown">
                <button class="btn btn-ghost btn-sm" type="button" data-dropdown-toggle aria-haspopup="true" aria-expanded="false">
                    <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                    <span class="hide-sm">{{ \Illuminate\Support\Str::limit($user->name, 22) }}</span>
                </button>
                <div class="dropdown__menu" role="menu">
                    <div class="small muted dropdown__label">{{ $user->email }}</div>
                    <a href="{{ route('account.security') }}" role="menuitem">Minha conta e segurança</a>
                    <button type="button" data-theme-set="light" role="menuitem">Tema claro</button>
                    <button type="button" data-theme-set="dark" role="menuitem">Tema escuro</button>
                    <button type="button" data-theme-set="system" role="menuitem">Tema do sistema</button>
                    <form method="post" action="{{ route('logout') }}">@csrf<button type="submit" role="menuitem">Sair</button></form>
                </div>
            </div>
        </header>

        <main class="content" id="conteudo">
            @include('partials.flash')
            @include('partials.billing-banner')
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
