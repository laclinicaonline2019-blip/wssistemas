<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Services\Ai\AiGateway;
use App\Support\Legal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * 1.1.18 — API pública SOMENTE LEITURA dos planos para o site comercial (wsfinancasemdia.com.br).
 * Devolve só o que já é público na página de preços: nome, descrição, público (PF/PJ), preços mensal/anual, recursos e
 * limites dos planos ATIVOS. Nenhum id interno, cliente, assinatura, faturamento ou configuração. Planos desativados
 * no painel somem do site automaticamente (cache de 60 s). CORS restrito ao domínio do site (config wsf.site_origins).
 */
class PublicApiController extends Controller
{
    public const VERSION = 1;

    public function plans(Request $request): JsonResponse
    {
        // só planos à venda (pagos) e os "sob consulta"; plano gratuito/de cortesia é interno e não aparece no site
        $plans = Plan::query()->where('active', true)->orderBy('sort')->get()->filter(fn (Plan $p) => $p->purchasable() || $p->isCustom())->map(fn (Plan $p) => $this->plan($p))->values();

        $body = [
            'versao' => self::VERSION,
            'atualizado_em' => now()->toIso8601String(),
            'moeda' => 'BRL',
            'cadastro_url' => route('signup'),
            'planos' => $plans,
            'empresa' => array_filter(['nome' => Legal::raw('nome_fantasia') ?: config('wsf.brand.company_legal'), 'email_suporte' => Legal::raw('email_suporte') ?: null]),
        ];

        return $this->cors($request, response()->json($body, 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
            ->header('Cache-Control', 'public, max-age=60')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    public function preflight(Request $request): Response
    {
        return $this->cors($request, response('', 204))->header('Access-Control-Max-Age', '600');
    }

    private function plan(Plan $p): array
    {
        $aud = $p->audience();
        $on = array_filter((array) ($p->features ?? []));
        if (! AiGateway::externalEnabled()) {
            unset($on['ai']);   // IA externa desligada no painel: não anunciar
        }
        $features = array_values(array_intersect_key(Plan::FEATURES, $on));
        $out = [
            'codigo' => $p->code,
            'nome' => $p->name,
            'descricao' => $p->description,
            'publico' => $aud,                                   // pf | pj | consulta
            'sob_consulta' => ! $p->purchasable(),
            'disponivel' => $p->purchasable(),
            'mensal' => $this->price($p, 'monthly', false),
            'anual' => $this->price($p, 'yearly', false),
            'limites' => ['empresas' => (int) $p->max_companies, 'usuarios' => (int) $p->max_users, 'mensagens_whatsapp_mes' => (int) $p->whatsapp_messages_month],
            'recursos' => $features,
            'contratar_url' => $p->purchasable() ? route('signup', ['plano' => $p->code, 'ciclo' => 'mensal', 'tipo' => $aud === 'pf' ? 'pf' : 'pj']) : null,
            'contratar_anual_url' => $p->sellsCycle('yearly') ? route('signup', ['plano' => $p->code, 'ciclo' => 'anual', 'tipo' => $aud === 'pf' ? 'pf' : 'pj']) : null,
        ];
        if ($p->sellsAi()) {
            $out['com_ia'] = ['mensal' => $this->price($p, 'monthly', true), 'anual' => $this->price($p, 'yearly', true)];
        }

        return $out;
    }

    private function price(Plan $p, string $cycle, bool $ai): array
    {
        $c = $p->priceFor($cycle, $ai);

        return ['centavos' => $c, 'texto' => $p->priceLabel($cycle, $ai)];
    }

    private function cors(Request $request, $response)
    {
        $origin = (string) $request->headers->get('Origin', '');
        if ($origin !== '' && in_array(rtrim($origin, '/'), config('wsf.site_origins', []), true)) {
            $response->headers->set('Access-Control-Allow-Origin', $origin);
            $response->headers->set('Access-Control-Allow-Methods', 'GET, OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', 'Accept');
            $response->headers->set('Vary', 'Origin');
        }

        return $response;
    }
}
