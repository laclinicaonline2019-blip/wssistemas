<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 1.1.18 — sem teste grátis: enquanto o primeiro pagamento não for confirmado (e sem cortesia do proprietário), a conta
 * só acessa contratação/pagamento, assinatura, privacidade (LGPD), segurança e suporte. Lançamentos, consultas
 * financeiras, relatórios, importação, usuários, empresas e WhatsApp ficam bloqueados — inclusive por chamada direta
 * aos endpoints (JSON 402).
 */
class EnsurePaidAccess
{
    /** rotas liberadas antes do pagamento */
    public const OPEN = ['onboarding', 'onboarding.*', 'billing.*', 'lgpd.*', 'app.switch', 'support'];

    public function handle(Request $request, Closure $next): Response
    {
        $account = $request->attributes->get('account');
        if (! $account || ! $account->awaitingPayment() || $request->routeIs(...self::OPEN)) {
            return $next($request);
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Acesso liberado somente após a confirmação do pagamento.', 'reason' => 'pagamento'], 402);
        }

        return redirect()->route('onboarding');
    }
}
