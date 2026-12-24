<?php
declare(strict_types=1);

/**
 * Catálogo mestre: cada procedimento existe uma vez só, e várias clínicas oferecem com preços diferentes.
 * A "chave" ignora acentos, preposições e abreviações, para que "USG abdome total" e "Ultrassom de Abdome Total" sejam o mesmo.
 */
final class Procedimentos
{
    private const TROCAS = ['/\b(?:ultra ?som|ultrassonografia|ultra ?sonografia|usg|ecografia)\b/' => 'ultrassom', '/\b(?:raios? x|rx|radiografia)\b/' => 'raiox', '/\b(?:tc|tomografia computadorizada)\b/' => 'tomografia',
        '/\b(?:rm|ressonancia magnetica)\b/' => 'ressonancia', '/\becg\b/' => 'eletrocardiograma', '/\bfisio\b/' => 'fisioterapia', '/\b(?:sessoes|sessao)\b/' => 'sessao', '/\bdentaria\b|\bdentario\b/' => 'dental'];

    public static function chave(string $nome): string
    {
        $t = str_replace('-', ' ', slugify($nome));
        foreach (self::TROCAS as $re => $por) $t = (string)preg_replace($re, $por, $t);
        $t = (string)preg_replace('/\b(?:de|da|do|das|dos|com|e|em|para|a|o|no|na)\b/', ' ', $t);
        return mb_substr(trim((string)preg_replace('/\s+/', ' ', $t)), 0, 190);
    }

    public static function slugLivre(string $nome, int $fora = 0): string
    {
        $b = $s = mb_substr(slugify($nome), 0, 180);
        for ($i = 2; DB::value('SELECT COUNT(*) FROM procedures WHERE slug = ? AND id <> ?', [$s, $fora]); $i++) $s = "$b-$i";
        return $s;
    }

    /** Procura pelo nome ou por um sinônimo exato. Prefere a categoria informada e o que já está aprovado. */
    public static function achar(string $nome, ?int $categoryId = null): ?array
    {
        $k = self::chave($nome);
        if ($k === '') return null;
        $ordem = " ORDER BY CASE WHEN category_id = ? THEN 0 ELSE 1 END, CASE WHEN status = 'aprovado' THEN 0 ELSE 1 END, id LIMIT 1";
        if ($p = DB::one("SELECT * FROM procedures WHERE chave = ? AND status <> 'recusado'" . $ordem, [$k, (int)$categoryId])) return $p;
        foreach (DB::all("SELECT * FROM procedures WHERE status <> 'recusado' AND sinonimos IS NOT NULL AND sinonimos <> ''" . ($categoryId ? ' AND category_id = ' . $categoryId : '')) as $p) {
            foreach (explode(',', $p['sinonimos']) as $s) if (self::chave($s) === $k) return $p;
        }
        return null;
    }

    /** Nomes parecidos já cadastrados, para o administrador evitar duplicados. */
    public static function parecidos(string $nome, int $fora = 0): array
    {
        $k = self::chave($nome); $r = [];
        foreach (DB::all("SELECT p.id, p.nome, p.chave, p.sinonimos, c.nome AS categoria FROM procedures p JOIN categories c ON c.id = p.category_id WHERE p.id <> ? AND p.status = 'aprovado'", [$fora]) as $p) {
            similar_text($k, $p['chave'], $x);
            if ($x >= 78) $r[] = $p + ['semelhanca' => (int)$x];
        }
        usort($r, fn($a, $b) => $b['semelhanca'] <=> $a['semelhanca']);
        return array_slice($r, 0, 5);
    }

    /** Clínica pediu a inclusão de um procedimento que não existe. Só aparece no site depois da aprovação. */
    public static function sugerir(string $nome, int $categoryId, int $clinicId): array
    {
        $nome = trim((string)preg_replace('/\s+/', ' ', $nome));
        if (mb_strlen($nome) < 4 || mb_strlen($nome) > 190) throw new RuntimeException('Dê um nome claro ao procedimento (4 a 190 letras).');
        if ($p = self::achar($nome, $categoryId)) return $p;
        $cat = DB::one('SELECT * FROM categories WHERE id = ?', [$categoryId]);
        $livre = setting('catalogo_aprovacao', '1') !== '1';
        $id = DB::insert('procedures', ['category_id' => $categoryId, 'nome' => $nome, 'slug' => self::slugLivre($nome), 'chave' => self::chave($nome), 'status' => $livre ? 'aprovado' : 'pendente', 'sugerido_por_clinic_id' => $clinicId,
            'requer_avaliacao' => (int)$cat['requer_avaliacao'], 'exige_habilitacao' => (int)$cat['exige_habilitacao'], 'permite_campanha' => (int)$cat['permite_campanha'], 'aviso' => $cat['aviso'], 'created_at' => now()]);
        if (!$livre) Auth::avisarAdmins('Procedimento sugerido para o catálogo: ' . mb_substr($nome, 0, 120), 'admin/procedimentos?status=pendente', 'catalogo');
        return DB::one('SELECT * FROM procedures WHERE id = ?', [$id]);
    }

    /** Junta dois cadastros repetidos: as ofertas passam para o que fica, e o nome antigo vira sinônimo. */
    public static function juntar(int $de, int $para): void
    {
        $a = DB::one('SELECT * FROM procedures WHERE id = ?', [$de]); $b = DB::one('SELECT * FROM procedures WHERE id = ?', [$para]);
        if (!$a || !$b || $de === $para) throw new RuntimeException('Escolha dois procedimentos diferentes.');
        if (DB::value("SELECT COUNT(*) FROM commission_rules WHERE tipo = 'procedimento' AND alvo_id = ?", [$de])) throw new RuntimeException('"' . $a['nome'] . '" tem comissão própria em alguma clínica. Retire essa regra antes de juntar.');
        DB::tx(function () use ($a, $b) {
            DB::run('UPDATE offers SET procedure_id = ?, category_id = ? WHERE procedure_id = ?', [$b['id'], $b['category_id'], $a['id']]);
            DB::run('UPDATE quote_items SET procedure_id = ? WHERE procedure_id = ?', [$b['id'], $a['id']]);
            $sin = array_unique(array_filter(array_map('trim', explode(',', $b['sinonimos'] . ',' . $a['nome'] . ',' . $a['sinonimos']))));
            DB::update('procedures', ['sinonimos' => implode(', ', $sin), 'updated_at' => now()], 'id = :id', ['id' => $b['id']]);
            DB::update('procedures', ['status' => 'recusado', 'ativo' => 0, 'motivo' => 'Unido a ' . mb_substr($b['nome'], 0, 200), 'updated_at' => now()], 'id = :id', ['id' => $a['id']]);
        });
    }

    /** Tem oferta, orçamento ou regra ligada? Então só pode ser desativado. */
    public static function emUso(int $id): bool
    {
        return (bool)DB::value("SELECT (SELECT COUNT(*) FROM offers WHERE procedure_id = ?) + (SELECT COUNT(*) FROM quote_items WHERE procedure_id = ?) + (SELECT COUNT(*) FROM commission_rules WHERE tipo = 'procedimento' AND alvo_id = ?)", [$id, $id, $id]);
    }

    /** Liga ofertas antigas ao catálogo. Pacotes ficam como estão; o resto vira (ou reaproveita) um procedimento aprovado. */
    public static function ligarOfertas(): void
    {
        foreach (DB::all("SELECT o.*, c.slug AS cat_slug FROM offers o JOIN categories c ON c.id = o.category_id WHERE o.procedure_id IS NULL AND o.tipo = 'procedimento' ORDER BY o.id") as $o) {
            $tipo = (int)$o['sessoes'] > 1 ? 'sessoes' : (trim((string)$o['itens_pacote']) !== '' || $o['cat_slug'] === 'pacotes-de-exames' ? 'pacote' : 'procedimento');
            if ($tipo === 'pacote') { DB::run('UPDATE offers SET tipo = ? WHERE id = ?', [$tipo, $o['id']]); continue; }
            $nome = trim((string)preg_replace('/\(cópia\)|\([^)]*\)/u', '', $o['titulo'])) ?: $o['titulo'];
            $p = self::achar($o['titulo'], (int)$o['category_id']) ?? self::achar($nome, (int)$o['category_id']);
            if (!$p || (int)$p['category_id'] !== (int)$o['category_id']) {
                $cat = DB::one('SELECT * FROM categories WHERE id = ?', [$o['category_id']]);
                $id = DB::insert('procedures', ['category_id' => $o['category_id'], 'nome' => $nome, 'slug' => self::slugLivre($nome), 'chave' => self::chave($nome), 'status' => 'aprovado',
                    'requer_avaliacao' => (int)$cat['requer_avaliacao'], 'exige_habilitacao' => (int)$cat['exige_habilitacao'], 'permite_campanha' => (int)$cat['permite_campanha'], 'aviso' => $cat['aviso'], 'created_at' => now()]);
            } else $id = (int)$p['id'];
            DB::run('UPDATE offers SET procedure_id = ?, tipo = ? WHERE id = ?', [$id, $tipo, $o['id']]);
        }
    }

    public static function lista(?int $categoryId = null): array
    {
        return DB::all("SELECT p.* FROM procedures p JOIN categories c ON c.id = p.category_id WHERE p.status = 'aprovado' AND p.ativo = 1 AND c.ativo = 1" . ($categoryId ? ' AND (c.id = ' . $categoryId . ' OR c.parent_id = ' . $categoryId . ')' : '') . ' ORDER BY p.ordem, p.nome');
    }
}
