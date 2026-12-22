<?php
declare(strict_types=1);

/** Clientes que chegam pelo WhatsApp, pelo formulário do site ou cadastrados à mão. */
final class Contacts
{
    /**
     * Chave única do telefone: DDD + 8 últimos dígitos. O WhatsApp às vezes entrega o
     * número sem o nono dígito, então "85 99999-0000" e "85 9999-0000" são a mesma pessoa.
     */
    public static function phoneKey(?string $phone): string
    {
        $d = ltrim(only_digits($phone), '0');
        if (strlen($d) >= 12 && str_starts_with($d, '55')) $d = substr($d, 2);
        return in_array(strlen($d), [10, 11], true) ? substr($d, 0, 2) . substr($d, -8) : '';
    }

    public static function byPhone(?string $phone): ?array
    {
        $k = self::phoneKey($phone);
        return $k === '' ? null : DB::one('SELECT * FROM contacts WHERE telefone_chave = ?', [$k]);
    }

    /** Cria o cliente ou devolve o existente. Dados já preenchidos não são sobrescritos. */
    public static function upsert(string $nome, string $telefone, string $origem, array $extra = []): array
    {
        $chave = self::phoneKey($telefone);
        if ($chave === '') throw new RuntimeException('Informe um telefone com DDD. Ex.: (85) 99999-0000.');
        $nome = mb_substr(trim($nome), 0, 150);
        $c = DB::one('SELECT * FROM contacts WHERE telefone_chave = ?', [$chave]);
        if ($c) {
            $up = [];
            foreach (['bairro', 'cidade', 'user_id', 'consentimento_em'] as $k) if (empty($c[$k]) && !empty($extra[$k])) $up[$k] = $extra[$k];
            if ($nome !== '' && $c['nome'] === 'Cliente WhatsApp') $up['nome'] = $nome;
            if ($up) DB::update('contacts', $up, 'id = :id', ['id' => $c['id']]);
            return DB::one('SELECT * FROM contacts WHERE id = ?', [$c['id']]);
        }
        do { $codigo = 'AM' . random_code(5); } while (DB::value('SELECT COUNT(*) FROM contacts WHERE codigo = ?', [$codigo]));
        // Indicação só vale na chegada do cliente: quem já é cliente não pode "virar" indicado depois.
        $padrinho = !empty($extra['indicacao']) ? DB::one('SELECT id FROM contacts WHERE codigo = ?', [strtoupper(trim((string)$extra['indicacao']))]) : null;
        $id = DB::insert('contacts', [
            'codigo' => $codigo, 'nome' => $nome !== '' ? $nome : 'Cliente WhatsApp', 'telefone' => mb_substr(trim($telefone), 0, 20),
            'telefone_chave' => $chave, 'bairro' => ($extra['bairro'] ?? '') ?: null, 'cidade' => ($extra['cidade'] ?? '') ?: null,
            'origem' => $origem, 'user_id' => $extra['user_id'] ?? null, 'indicado_por' => $padrinho['id'] ?? null,
            'consentimento_em' => $extra['consentimento_em'] ?? null, 'observacao' => ($extra['observacao'] ?? '') ?: null, 'created_at' => now(),
        ]);
        return DB::one('SELECT * FROM contacts WHERE id = ?', [$id]) + ['novo' => true];
    }

    public static function originLabel(string $o): string
    {
        return ['whatsapp' => 'WhatsApp', 'site' => 'Site', 'manual' => 'Cadastro manual'][$o] ?? $o;
    }
}
