<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Icons;
use Tests\TestCase;

/**
 * 1.1.16 — identidade visual: tema claro padrão, escuro só por escolha, menu lateral sem rolagem horizontal,
 * ícones SVG, cartões financeiros com cores semânticas e paleta com contraste WCAG AA. Nada de regra de negócio muda.
 */
class IdentidadeVisual1116Test extends TestCase
{
    private function css(): string
    {
        return (string) file_get_contents(public_path('assets/css/app.css'));
    }

    /** razão de contraste WCAG entre duas cores #RRGGBB */
    private function ratio(string $a, string $b): float
    {
        $lum = function (string $hex): float {
            [$r, $g, $b] = array_map(fn ($i) => hexdec(substr(ltrim($hex, '#'), $i, 2)) / 255, [0, 2, 4]);
            $f = fn ($v) => $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;

            return 0.2126 * $f($r) + 0.7152 * $f($g) + 0.0722 * $f($b);
        };
        [$l1, $l2] = [$lum($a), $lum($b)];

        return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
    }

    private function token(string $block, string $name): string
    {
        $this->assertMatchesRegularExpression('/--'.preg_quote($name, '/').':(#[0-9A-Fa-f]{6})/', $block, "token --$name");
        preg_match('/--'.preg_quote($name, '/').':(#[0-9A-Fa-f]{6})/', $block, $m);

        return $m[1];
    }

    public function test_tema_claro_e_o_padrao_e_o_escuro_so_vale_quando_escolhido(): void
    {
        $css = $this->css();
        // o tema escuro NÃO é ligado automaticamente pelo aparelho
        $this->assertStringNotContainsString('prefers-color-scheme: dark', $css);
        $this->assertStringNotContainsString('prefers-color-scheme:dark', $css);
        $this->assertStringContainsString(':root[data-theme="dark"]{', $css);
        // paleta pedida
        foreach (['--bg:#F1F5F9', '--surface:#FFFFFF', '--ink:#1E293B', '--muted:#475569', '--accent:#2563EB', '--pos:#059669'] as $t) {
            $this->assertStringContainsString($t, $css);
        }
        // variáveis antes indefinidas (causavam texto claro sobre cartão branco no escuro) agora existem
        $this->assertStringContainsString('--card:var(--surface)', $css);
        $this->assertStringContainsString('--brand:var(--accent)', $css);
        $this->assertStringNotContainsString('var(--card,#fff)', $css);

        $js = (string) file_get_contents(public_path('assets/js/theme.js'));
        $this->assertStringContainsString('localStorage.getItem("wsf-theme") === "dark"', $js);
    }

    public function test_cores_de_texto_tem_contraste_wcag_aa_nos_dois_temas(): void
    {
        $css = $this->css();
        $light = substr($css, strpos($css, ':root{'), strpos($css, ':root[data-theme="dark"]{') - strpos($css, ':root{'));
        $dark = substr($css, strpos($css, ':root[data-theme="dark"]{'));
        $dark = substr($dark, 0, strpos($dark, '}'));

        foreach (['light' => $light, 'dark' => $dark] as $tema => $b) {
            $surface = $this->token($b, 'surface');
            $bg = $this->token($b, 'bg');
            foreach (['ink', 'muted', 'pos-ink', 'danger-ink', 'warn-ink', 'accent-text'] as $t) {
                foreach ([$surface, $bg] as $fundo) {
                    $r = $this->ratio($this->token($b, $t), $fundo);
                    $this->assertGreaterThanOrEqual(4.5, $r, "$tema: --$t sobre $fundo = ".round($r, 2));
                }
            }
            // botão principal: texto branco sobre azul
            $this->assertGreaterThanOrEqual(4.5, $this->ratio($this->token($b, 'btn'), '#FFFFFF'));
        }
    }

    public function test_painel_do_cliente_tem_menu_lateral_icones_e_botao_de_tema(): void
    {
        [$account, $user, [$company]] = $this->makeClient();
        $html = $this->actingAs($user)->get('/app/planejamento')->assertOk()->getContent();

        $this->assertStringContainsString('class="side"', $html);
        $this->assertStringContainsString('id="nav-open"', $html);           // gaveta do celular (sem JS)
        $this->assertStringContainsString('data-theme-toggle', $html);
        $this->assertStringContainsString('assets/js/theme.js', $html);
        $this->assertStringContainsString('<svg class="ic"', $html);
        // cartões financeiros com cores semânticas, sem cor fixa no HTML
        $this->assertStringContainsString('class="kpi pos"', $html);
        $this->assertStringContainsString('class="kpi neg"', $html);
        $this->assertStringNotContainsString('#b42318', $html);
        // menus do cliente continuam todos lá
        foreach (['Resumo', 'Lançamentos', 'Planejamento', 'Empresas e contas', 'Usuários', 'WhatsApp', 'Assinatura', 'Auditoria', 'Segurança', 'Sair'] as $item) {
            $this->assertStringContainsString($item, $html);
        }
        $this->actingAs($user)->get('/app/resumo')->assertOk()->assertSee('kpi pos', false);
        $this->actingAs($user)->get('/app')->assertOk()->assertSee('id="app"', false)->assertSee('id="mesLabel"', false);
    }

    public function test_painel_do_proprietario_e_paginas_publicas_com_a_nova_identidade(): void
    {
        $owner = User::query()->create(['name' => 'Dono', 'email' => 'dono116@t.local', 'password' => 'Senha@Forte123', 'is_platform_admin' => true]);
        $html = $this->actingAs($owner)->get('/admin')->assertOk()->getContent();
        $this->assertStringContainsString('Painel do proprietário', $html);
        foreach (['Clientes', 'Planos e preços', 'Faturamento', 'Lembretes de renovação', 'Sistema e backups', 'Atualizações'] as $item) {
            $this->assertStringContainsString($item, $html);
        }
        $this->assertStringContainsString('data-theme-toggle', $html);

        auth()->logout();
        foreach (['/', '/entrar', '/cadastro', '/privacidade', '/termos'] as $url) {
            $this->get($url)->assertOk()->assertSee('data-theme-toggle', false)->assertSee('assets/js/theme.js', false);
        }
    }

    public function test_icones_sao_svg_decorativos_e_tem_reserva_segura(): void
    {
        $svg = (string) icon('home');
        $this->assertStringStartsWith('<svg class="ic"', $svg);
        $this->assertStringContainsString('aria-hidden="true"', $svg);
        $this->assertStringContainsString('stroke="currentColor"', $svg);
        $this->assertSame((string) Icons::svg('info'), (string) icon('nao-existe'));
        $this->assertStringContainsString('class="a&quot;b"', (string) icon('home', 'a"b'));
    }
}
