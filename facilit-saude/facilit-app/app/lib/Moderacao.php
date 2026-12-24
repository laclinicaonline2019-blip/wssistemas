<?php
declare(strict_types=1);

/** Conferência das imagens enviadas pelas clínicas e varredura de textos com contato comercial. */
final class Moderacao
{
    public const TIPOS = ['foto' => 'Foto da galeria', 'logo' => 'Logomarca', 'capa' => 'Capa da página'];

    public static function ligada(): bool { return setting('moderar_imagens', '1') === '1'; }

    /** Devolve true se a imagem já pode ser publicada. */
    public static function imagem(int $clinicId, string $tipo, string $arquivo, ?int $alvo = null): bool
    {
        $livre = !self::ligada();
        if ($tipo !== 'foto') DB::run("UPDATE moderation SET status = 'substituida', decidido_em = ? WHERE clinic_id = ? AND tipo = ? AND status = 'pendente'", [now(), $clinicId, $tipo]);
        DB::insert('moderation', ['clinic_id' => $clinicId, 'tipo' => $tipo, 'alvo_id' => $alvo, 'arquivo' => $arquivo, 'status' => $livre ? 'livre' : 'pendente', 'created_at' => now()]);
        return $livre;
    }

    public static function decidir(array $m, bool $aprovar, string $motivo): void
    {
        if (!$aprovar && mb_strlen($motivo) < 3) throw new RuntimeException('Informe o motivo da recusa.');
        DB::tx(function () use ($m, $aprovar, $motivo) {
            if (!DB::run("UPDATE moderation SET status = ?, motivo = ?, user_id = ?, decidido_em = ? WHERE id = ? AND status IN ('pendente','livre')",
                [$aprovar ? 'aprovada' : 'recusada', $motivo ?: null, Auth::id(), now(), $m['id']])->rowCount()) throw new RuntimeException('Esta imagem já foi conferida.');
            if ($m['tipo'] === 'foto') DB::run('UPDATE clinic_photos SET aprovada = ? WHERE id = ?', [$aprovar ? 1 : 0, $m['alvo_id']]);
            elseif ($aprovar) DB::run("UPDATE clinics SET {$m['tipo']} = ? WHERE id = ?", [$m['arquivo'], $m['clinic_id']]);
            else DB::run("UPDATE clinics SET {$m['tipo']} = NULL WHERE id = ? AND {$m['tipo']} = ?", [$m['clinic_id'], $m['arquivo']]);
        });
        if (!$aprovar) notify(null, (int)$m['clinic_id'], self::TIPOS[$m['tipo']] . ' recusada: ' . mb_substr($motivo, 0, 180), $m['tipo'] === 'foto' ? 'painel/fotos' : 'painel/perfil', 'conta');
    }

    /** Textos publicados que ainda têm contato (cadastrados antes desta regra). Na tela pública eles já saem mascarados. */
    public static function varredura(): array
    {
        $r = [];
        $ver = function (string $onde, array $linhas, array $campos, string $link) use (&$r) {
            foreach ($linhas as $l) foreach ($campos as $k) if ($a = Contatos::achar($l[$k] ?? '')) {
                $r[] = ['onde' => $onde, 'clinica' => $l['clinica'], 'texto' => mb_substr((string)$l[$k], 0, 200), 'achado' => implode(', ', $a), 'link' => str_replace('{id}', (string)$l['clinic_id'], $link), 'offer_id' => $onde === 'Procedimento' ? $l['id'] : null];
            }
        };
        $ver('Página da clínica', DB::all("SELECT id AS clinic_id, nome AS clinica, nome, descricao, horario, complemento FROM clinics WHERE status = 'ativa'"), ['nome', 'descricao', 'horario', 'complemento'], 'admin/clinicas/{id}');
        $ver('Procedimento', DB::all('SELECT o.id, o.clinic_id, c.nome AS clinica, o.titulo, o.descricao, o.preparo, o.itens_pacote, o.prazo_resultado FROM offers o JOIN clinics c ON c.id = o.clinic_id WHERE o.ativo = 1'), ['titulo', 'descricao', 'preparo', 'itens_pacote', 'prazo_resultado'], 'admin/clinicas/{id}');
        $ver('Médico', DB::all('SELECT d.clinic_id, c.nome AS clinica, d.nome, d.bio FROM doctors d JOIN clinics c ON c.id = d.clinic_id WHERE d.ativo = 1'), ['nome', 'bio'], 'admin/clinicas/{id}');
        $ver('Legenda de foto', DB::all('SELECT f.clinic_id, c.nome AS clinica, f.legenda FROM clinic_photos f JOIN clinics c ON c.id = f.clinic_id'), ['legenda'], 'admin/clinicas/{id}');
        $ver('Resposta a avaliação', DB::all('SELECT r.clinic_id, c.nome AS clinica, r.resposta FROM reviews r JOIN clinics c ON c.id = r.clinic_id WHERE r.resposta IS NOT NULL'), ['resposta'], 'admin/avaliacoes');
        return $r;
    }
}
