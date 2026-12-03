<?php

namespace App\Modules\Queue\Http\Controllers\Web;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Modules\Organization\Models\Branch;
use App\Modules\Platform\Models\Company;
use App\Modules\Queue\Models\QueueTicket;
use App\Modules\Queue\Services\QueueService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Totem de autoatendimento (sem login, acesso pelo endereço secreto da unidade):
 * o paciente toca no tipo de atendimento e recebe a senha impressa, por ordem de chegada.
 * A chamada continua pela recepção/consultório e aparece no painel da TV.
 */
class KioskController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly QueueService $queue,
    ) {}

    public function show(string $token): View
    {
        $branch = $this->branch($token);

        return view('queue.kiosk', ['branch' => $branch, 'token' => $token, 'types' => $this->types($branch),
            'company' => $this->context->runAsSystem(fn () => Company::query()->find($branch->company_id))]);
    }

    public function issue(Request $request, string $token): RedirectResponse
    {
        $branch = $this->branch($token);
        $types = $this->types($branch);
        $data = $request->validate(['type' => ['required', Rule::in(array_keys($types))]]);

        $ticket = $this->context->runFor($branch->company_id, fn () => $this->queue->issue(null, [
            'branch_id' => $branch->id, 'type' => $data['type'], 'notes' => 'Totem de autoatendimento',
        ]));

        return redirect()->route('kiosk.ticket', [$token, $ticket->id]);
    }

    public function ticket(string $token, string $ticketId): View
    {
        $branch = $this->branch($token);

        return $this->context->runFor($branch->company_id, function () use ($branch, $token, $ticketId) {
            // Só senhas do próprio totem, desta unidade e de hoje.
            $ticket = QueueTicket::query()->where('branch_id', $branch->id)->whereNull('created_by')
                ->where('service_date', CarbonImmutable::now($branch->timezone)->toDateString())
                ->findOrFail($ticketId);
            $company = Company::query()->findOrFail($branch->company_id);

            return view('queue.ticket-print', [
                'ticket' => $ticket, 'company' => $company, 'branch' => $branch,
                'width' => (int) $company->setting('print.thermal_width_mm', 80),
                'ahead' => QueueTicket::query()->where('branch_id', $branch->id)->where('service_date', $ticket->service_date)
                    ->where('status', 'waiting')->where('arrived_at', '<', $ticket->arrived_at)->count(),
                'returnUrl' => route('kiosk.show', $token),
                'returnAfter' => (int) data_get($branch->settings, 'kiosk.return_seconds', 8),
            ]);
        });
    }

    /** @return array<string, array{prefix: string, label: string, priority: bool}> */
    private function types(Branch $branch): array
    {
        $all = $this->queue->types();
        $enabled = (array) data_get($branch->settings, 'kiosk.types', array_keys($all));

        return array_intersect_key($all, array_flip($enabled)) ?: $all;
    }

    private function branch(string $token): Branch
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1, 404);

        $branchId = Cache::remember(self::cacheKey($token), 300, fn () => $this->context->runAsSystem(
            fn () => Branch::query()->where('status', 'active')->where('settings->kiosk->token', $token)->value('id')
        ));

        $branch = $branchId ? $this->context->runAsSystem(fn () => Branch::query()->whereKey($branchId)->where('status', 'active')->first()) : null;

        // Confere o token (tempo constante) e se o totem continua ligado e a clínica ativa.
        abort_unless($branch !== null && hash_equals((string) data_get($branch->settings, 'kiosk.token', ''), $token)
            && data_get($branch->settings, 'kiosk.enabled', false), 404);
        $company = $this->context->runAsSystem(fn () => Company::query()->find($branch->company_id));
        abort_unless($company !== null && $company->isOperational(), 404);

        return $branch;
    }

    public static function cacheKey(string $token): string
    {
        return 'kiosk-token:'.hash('sha256', $token);
    }
}
