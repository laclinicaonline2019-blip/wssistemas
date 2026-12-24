<?php
declare(strict_types=1);

/** Cria as tabelas e os dados iniciais. Usado por public/install.php e pela linha de comando. */
final class Installer
{
    public static function createSchema(): void
    {
        $existe = DB::driver() === 'sqlite'
            ? DB::value("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='users'")
            : DB::value("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'users'");
        if ($existe) throw new RuntimeException('Este banco de dados já tem as tabelas do Facilit Saúde. Use um banco vazio (ou apague as tabelas antes).');
        foreach (Upgrade::statements((string)file_get_contents(__DIR__ . '/schema.sql')) as $stmt) DB::pdo()->exec($stmt);
        Upgrade::run();
    }

    public static function seedBase(string $adminNome, string $adminEmail, string $adminSenha): void
    {
        $settings = [
            'comissao_padrao'       => '15',
            'modo_demo'             => '1',
            'ambiente_pagamento'    => 'sandbox',
            'gateways_ativos'       => 'asaas,mercadopago,cielo',
            'asaas_api_key'         => '',
            'asaas_webhook_token'   => bin2hex(random_bytes(16)),
            'mp_client_id'          => '',
            'mp_client_secret'      => '',
            'mp_public_key'         => '',
            'mp_webhook_secret'     => '',
            'cielo_merchant_id'     => '',
            'cielo_client_secret'   => '',
            'contato_whatsapp'      => '',
            'contato_email'         => '',
            'cidade_padrao'         => 'Fortaleza',
            'uf_padrao'             => 'CE',
            'pedido_expira_horas'   => '48',
        ];
        foreach ($settings as $k => $v) set_setting($k, $v);

        $cats = [
            ['Consultas', 'consultas', 'stethoscope', 'Consultas com médicos especialistas', 1],
            ['Exames laboratoriais', 'exames-laboratoriais', 'flask', 'Hemograma, glicemia, colesterol e mais', 2],
            ['Pacotes de exames', 'pacotes-de-exames', 'package', 'Check-ups completos com preço fechado', 3],
            ['Raio-X', 'raio-x', 'bone', 'Radiografias digitais', 4],
            ['Tomografia', 'tomografia', 'scan', 'Tomografia computadorizada', 5],
            ['Ultrassonografia', 'ultrassonografia', 'wave', 'Ultrassom geral, obstétrico e doppler', 6],
            ['Exame toxicológico', 'exame-toxicologico', 'shield', 'Toxicológico para CNH e concursos', 7],
            ['Eletrocardiograma', 'eletrocardiograma', 'heart', 'Eletro, holter e MAPA', 8],
            ['Ressonância', 'ressonancia', 'magnet', 'Ressonância magnética', 9],
            ['Vacinas', 'vacinas', 'syringe', 'Vacinação particular', 10],
        ];
        foreach ($cats as [$nome, $slug, $icone, $desc, $ordem]) {
            DB::insert('categories', ['nome' => $nome, 'slug' => $slug, 'icone' => $icone, 'descricao' => $desc, 'ordem' => $ordem, 'ativo' => 1, 'created_at' => now()]);
        }

        $esp = ['Cardiologia', 'Clínica Geral', 'Dermatologia', 'Endocrinologia', 'Gastroenterologia', 'Ginecologia e Obstetrícia',
            'Neurologia', 'Oftalmologia', 'Ortopedia', 'Otorrinolaringologia', 'Pediatria', 'Psiquiatria', 'Urologia',
            'Pneumologia', 'Nutrologia', 'Reumatologia', 'Angiologia', 'Geriatria', 'Mastologia', 'Radiologia'];
        foreach ($esp as $n) DB::insert('specialties', ['nome' => $n, 'slug' => slugify($n), 'ativo' => 1]);

        DB::insert('users', [
            'role' => 'admin', 'nome' => $adminNome, 'email' => mb_strtolower($adminEmail),
            'password_hash' => password_hash($adminSenha, PASSWORD_DEFAULT), 'ativo' => 1, 'created_at' => now(),
        ]);
        Upgrade::catalogo();
    }

    /** Dados de demonstração: 5 clínicas em Fortaleza com médicos e procedimentos. */
    public static function seedDemo(): void
    {
        $cat = fn(string $slug) => (int)DB::value('SELECT id FROM categories WHERE slug = ?', [$slug]);
        $esp = fn(string $nome) => (int)DB::value('SELECT id FROM specialties WHERE nome = ?', [$nome]);
        $senha = password_hash('clinica123', PASSWORD_DEFAULT);

        $clinicas = [
            ['Clínica Vida Plena', 'Aldeota', 'Av. Santos Dumont', '2100', '(85) 3333-1001', 'Consultas, exames de imagem e laboratório no coração da Aldeota.', 10.0],
            ['Laboratório Bem Estar', 'Messejana', 'Av. Frei Cirilo', '3400', '(85) 3333-1002', 'Exames laboratoriais com coleta rápida e resultado online.', null],
            ['Centro de Imagem Litoral', 'Meireles', 'Rua Silva Jatahy', '850', '(85) 3333-1003', 'Raio-X, ultrassom e tomografia com laudo em até 48h.', null],
            ['Policlínica Popular Parangaba', 'Parangaba', 'Av. João Pessoa', '6200', '(85) 3333-1004', 'Atendimento acessível para toda a família.', null],
            ['CardioCenter Papicu', 'Papicu', 'Av. Engenheiro Santana Jr.', '1500', '(85) 3333-1005', 'Especialistas em coração: consultas, eletro, holter e MAPA.', null],
        ];
        $cnpjs = ['11222333000181', '45723174000110', '19131243000197', '33000167000101', '60701190000104'];

        $ids = [];
        foreach ($clinicas as $i => [$nome, $bairro, $end, $num, $tel, $desc, $com]) {
            $uid = DB::insert('users', [
                'role' => 'clinica', 'nome' => 'Gestor ' . $nome, 'email' => 'clinica' . ($i + 1) . '@demo.com',
                'password_hash' => $senha, 'telefone' => $tel, 'ativo' => 1, 'created_at' => now(),
            ]);
            $ids[] = DB::insert('clinics', [
                'user_id' => $uid, 'nome' => $nome, 'razao_social' => $nome . ' LTDA', 'cnpj' => $cnpjs[$i],
                'slug' => slugify($nome), 'descricao' => $desc, 'telefone' => $tel, 'whatsapp' => $tel,
                'cep' => '60000-000', 'endereco' => $end, 'numero' => $num, 'bairro' => $bairro, 'cidade' => 'Fortaleza', 'uf' => 'CE',
                'horario' => "Seg a Sex: 07h às 18h\nSáb: 07h às 12h", 'status' => 'ativa', 'commission_pct' => $com,
                'gateway' => 'demo',
                'aprovada_em' => now(), 'created_at' => now(),
            ]);
        }

        $docs = [
            [0, 'Dra. Ana Ribeiro', 'CRM-CE 12345', 'Clínica Geral'],
            [0, 'Dr. Carlos Menezes', 'CRM-CE 23456', 'Dermatologia'],
            [0, 'Dra. Juliana Prado', 'CRM-CE 34567', 'Ginecologia e Obstetrícia'],
            [3, 'Dr. Paulo Sales', 'CRM-CE 45678', 'Pediatria'],
            [3, 'Dra. Marta Lima', 'CRM-CE 56789', 'Ortopedia'],
            [3, 'Dr. Renato Alves', 'CRM-CE 67890', 'Oftalmologia'],
            [4, 'Dr. Fernando Castro', 'CRM-CE 78901', 'Cardiologia'],
            [4, 'Dra. Beatriz Nogueira', 'CRM-CE 89012', 'Cardiologia'],
            [2, 'Dr. Hugo Teixeira', 'CRM-CE 90123', 'Radiologia'],
        ];
        $docIds = [];
        foreach ($docs as [$ci, $nome, $crm, $e]) {
            $docIds[$nome] = DB::insert('doctors', ['clinic_id' => $ids[$ci], 'specialty_id' => $esp($e), 'nome' => $nome, 'conselho' => $crm, 'ativo' => 1, 'created_at' => now()]);
        }

        // [clínica, categoria, especialidade, médico, título, preço cheio, preço, estoque, prazo, preparo, itens]
        $ofertas = [
            [0, 'consultas', 'Clínica Geral', 'Dra. Ana Ribeiro', 'Consulta com Clínico Geral', 250, 120, 40, null, null, null],
            [0, 'consultas', 'Dermatologia', 'Dr. Carlos Menezes', 'Consulta Dermatológica', 350, 180, 20, null, null, null],
            [0, 'consultas', 'Ginecologia e Obstetrícia', 'Dra. Juliana Prado', 'Consulta Ginecológica', 320, 170, 25, null, null, null],
            [0, 'ultrassonografia', null, null, 'Ultrassom Abdome Total', 280, 150, 30, 'Na hora', 'Jejum de 8 horas.', null],
            [0, 'pacotes-de-exames', null, null, 'Check-up Básico Adulto', 390, 189, 50, '2 dias úteis', 'Jejum de 8 a 12 horas.', "Hemograma completo\nGlicemia em jejum\nColesterol total e frações\nTriglicerídeos\nTSH\nUreia e creatinina\nUrina tipo 1"],
            [1, 'exames-laboratoriais', null, null, 'Hemograma Completo', 45, 18, null, '1 dia útil', 'Não precisa de jejum.', null],
            [1, 'exames-laboratoriais', null, null, 'Glicemia em Jejum', 25, 9.9, null, '1 dia útil', 'Jejum de 8 horas.', null],
            [1, 'exames-laboratoriais', null, null, 'Colesterol Total e Frações', 60, 29.9, null, '1 dia útil', 'Jejum de 12 horas.', null],
            [1, 'exames-laboratoriais', null, null, 'TSH e T4 Livre', 90, 45, null, '2 dias úteis', null, null],
            [1, 'pacotes-de-exames', null, null, 'Check-up Completo (15 exames)', 690, 299, 30, '3 dias úteis', 'Jejum de 12 horas.', "Hemograma\nGlicemia\nHemoglobina glicada\nColesterol e frações\nTriglicerídeos\nTSH e T4\nTGO e TGP\nUreia e creatinina\nÁcido úrico\nVitamina D\nVitamina B12\nFerritina\nPSA (homens)\nUrina tipo 1\nParasitológico"],
            [1, 'exame-toxicologico', null, null, 'Exame Toxicológico CNH (C, D, E)', 180, 119, null, '5 a 7 dias úteis', 'Coleta de cabelo ou pelo. Leve documento com foto.', null],
            [2, 'raio-x', null, 'Dr. Hugo Teixeira', 'Raio-X de Tórax (PA e Perfil)', 120, 55, null, '24 horas', null, null],
            [2, 'raio-x', null, 'Dr. Hugo Teixeira', 'Raio-X de Coluna Lombar', 140, 69, null, '24 horas', null, null],
            [2, 'tomografia', null, 'Dr. Hugo Teixeira', 'Tomografia de Crânio', 650, 390, 15, '48 horas', 'Sem contraste não precisa de jejum.', null],
            [2, 'tomografia', null, 'Dr. Hugo Teixeira', 'Tomografia de Tórax', 700, 420, 15, '48 horas', null, null],
            [2, 'ultrassonografia', null, 'Dr. Hugo Teixeira', 'Ultrassom Obstétrico', 260, 140, 20, 'Na hora', 'Bexiga cheia (beber 1 litro de água 1h antes).', null],
            [2, 'ultrassonografia', null, 'Dr. Hugo Teixeira', 'Ultrassom de Mamas', 240, 130, 20, 'Na hora', null, null],
            [3, 'consultas', 'Pediatria', 'Dr. Paulo Sales', 'Consulta Pediátrica', 200, 99, 30, null, null, null],
            [3, 'consultas', 'Ortopedia', 'Dra. Marta Lima', 'Consulta Ortopédica', 260, 120, 25, null, null, null],
            [3, 'consultas', 'Oftalmologia', 'Dr. Renato Alves', 'Consulta Oftalmológica + Mapeamento', 300, 140, 20, null, null, null],
            [3, 'exames-laboratoriais', null, null, 'Hemograma Completo', 40, 15, null, '1 dia útil', 'Não precisa de jejum.', null],
            [3, 'raio-x', null, null, 'Raio-X de Tórax', 100, 49, null, '24 horas', null, null],
            [4, 'consultas', 'Cardiologia', 'Dr. Fernando Castro', 'Consulta Cardiológica', 400, 190, 20, null, null, null],
            [4, 'eletrocardiograma', 'Cardiologia', 'Dra. Beatriz Nogueira', 'Eletrocardiograma com Laudo', 120, 49, null, 'Na hora', null, null],
            [4, 'eletrocardiograma', 'Cardiologia', 'Dra. Beatriz Nogueira', 'Holter 24 horas', 350, 199, 10, '3 dias úteis', 'Tomar banho antes; não pode molhar o aparelho.', null],
            [4, 'pacotes-de-exames', 'Cardiologia', 'Dr. Fernando Castro', 'Check-up Cardiológico', 890, 449, 15, '3 dias úteis', 'Jejum de 12 horas para os exames de sangue.', "Consulta cardiológica\nEletrocardiograma\nEcocardiograma\nTeste ergométrico\nColesterol e frações\nGlicemia"],
        ];
        foreach ($ofertas as $k => [$ci, $c, $e, $d, $t, $cheio, $preco, $est, $prazo, $prep, $itens]) {
            DB::insert('offers', [
                'clinic_id' => $ids[$ci], 'category_id' => $cat($c), 'specialty_id' => $e ? $esp($e) : null,
                'doctor_id' => $d ? $docIds[$d] : null, 'titulo' => $t, 'slug' => slugify($t),
                'descricao' => 'Atendimento com hora marcada após a confirmação da clínica. Apresente o código do voucher na recepção.',
                'itens_pacote' => $itens, 'preparo' => $prep, 'prazo_resultado' => $prazo,
                'requer_agendamento' => 1, 'preco_cheio' => $cheio, 'preco' => $preco, 'estoque' => $est,
                'vendidos' => random_int(3, 160), 'validade_dias' => 60,
                'destaque_ate' => in_array($k, [4, 9, 13, 23], true) ? date('Y-m-d H:i:s', strtotime('+30 days')) : null,
                'ativo' => 1, 'created_at' => now(),
            ]);
        }

        DB::insert('coupons', [
            'codigo' => 'BEMVINDO10', 'descricao' => '10% na primeira compra', 'tipo' => 'pct', 'valor' => 10, 'minimo' => 50,
            'custeado_por' => 'plataforma', 'primeira_compra' => 1, 'ativo' => 1, 'created_at' => now(),
        ]);

        // Serviços declarados por cada clínica = categorias das ofertas
        Procedimentos::ligarOfertas();
        self::seedDemoNovas($ids);
        foreach (DB::all('SELECT DISTINCT clinic_id, category_id FROM offers') as $r) DB::insert('clinic_services', $r);
        self::seedDemoReviews($ids);
        self::seedDemoCampaigns($ids);

        DB::insert('users', [
            'role' => 'cliente', 'nome' => 'Maria Paciente', 'email' => 'paciente@demo.com',
            'password_hash' => password_hash('paciente123', PASSWORD_DEFAULT), 'cpf' => '529.982.247-25',
            'telefone' => '(85) 99999-0000', 'bairro' => 'Aldeota', 'cidade' => 'Fortaleza', 'uf' => 'CE',
            'ativo' => 1, 'aceite_termos_em' => now(), 'created_at' => now(),
        ]);
    }

    /** Equipe, coordenadas aproximadas dos bairros, fisioterapia, odontologia, estética e uma filial em Maceió. */
    private static function seedDemoNovas(array $ids): void
    {
        $geo = [[-3.7390, -38.4990], [-3.8310, -38.4920], [-3.7260, -38.4930], [-3.7760, -38.5650], [-3.7360, -38.4760]];
        $sem = ['seg' => ['07:00', '18:00'], 'ter' => ['07:00', '18:00'], 'qua' => ['07:00', '18:00'], 'qui' => ['07:00', '18:00'], 'sex' => ['07:00', '18:00'], 'sab' => ['07:00', '12:00']];
        foreach ($ids as $i => $id) {
            DB::update('clinics', ['lat' => $geo[$i][0], 'lng' => $geo[$i][1], 'horarios' => json_encode($sem), 'responsavel_tecnico' => 'Dra. Ana Ribeiro', 'registro_conselho' => 'CRM-CE 12345'], 'id = :id', ['id' => $id]);
            DB::insert('clinic_users', ['clinic_id' => $id, 'user_id' => DB::value('SELECT user_id FROM clinics WHERE id = ?', [$id]), 'papel' => 'responsavel', 'ativo' => 1, 'created_at' => now()]);
        }
        $m = DB::one('SELECT * FROM clinics WHERE id = ?', [$ids[0]]);
        $filial = DB::insert('clinics', ['user_id' => $m['user_id'], 'matriz_id' => $m['id'], 'nome' => 'Clínica Vida Plena Ponta Verde', 'razao_social' => $m['razao_social'], 'cnpj' => '11.222.333/0002-62', 'slug' => 'clinica-vida-plena-ponta-verde',
            'descricao' => 'Unidade de odontologia, fisioterapia e estética em Maceió.', 'telefone' => '(82) 3333-1006', 'whatsapp' => '(82) 3333-1006', 'cep' => '57035-000', 'endereco' => 'Av. Sandoval Arroxelas', 'numero' => '400', 'bairro' => 'Ponta Verde', 'cidade' => 'Maceió', 'uf' => 'AL',
            'horario' => $m['horario'], 'horarios' => json_encode($sem), 'responsavel_tecnico' => 'Dr. Davi Moura', 'registro_conselho' => 'CRO-AL 1234', 'lat' => -9.6620, 'lng' => -35.7060, 'status' => 'ativa', 'gateway' => 'demo', 'aprovada_em' => now(), 'created_at' => now()]);
        DB::insert('clinic_users', ['clinic_id' => $filial, 'user_id' => $m['user_id'], 'papel' => 'responsavel', 'ativo' => 1, 'created_at' => now()]);
        foreach ([['Avaliação Odontológica', 120, 60, 1], ['Limpeza Dental (Profilaxia)', 200, 110, 1], ['Tratamento de Canal', 900, 590, 1], ['Avaliação Fisioterapêutica', 150, 80, 1], ['Pacote de Sessões de Fisioterapia', 900, 550, 10], ['Limpeza de Pele', 180, 99, 1]] as [$n, $cheio, $p, $ses]) {
            $pr = Procedimentos::achar($n);
            DB::insert('offers', ['clinic_id' => $filial, 'category_id' => $pr['category_id'], 'procedure_id' => $pr['id'], 'tipo' => $ses > 1 ? 'sessoes' : 'procedimento', 'titulo' => $pr['nome'], 'slug' => slugify($pr['nome']), 'descricao' => 'Atendimento com hora marcada.', 'requer_agendamento' => 1,
                'preco_cheio' => $cheio, 'preco' => $p, 'vendidos' => 0, 'validade_dias' => 90, 'sessoes' => $ses, 'ativo' => 1, 'created_at' => now()]);
        }
    }

    /** Uma campanha no ar por clínica, para o carrossel de demonstração. */
    private static function seedDemoCampaigns(array $clinicIds): void
    {
        $textos = ['Semana do check-up', 'Exames de rotina em dia', 'Imagem com preço de campanha', 'Consultas da família', 'Mês do coração'];
        foreach ($clinicIds as $i => $cid) {
            $id = DB::insert('campaigns', ['clinic_id' => $cid, 'user_id' => DB::value('SELECT user_id FROM clinics WHERE id = ?', [$cid]), 'origem' => 'clinica', 'dia' => date('Y-m-d'), 'titulo' => $textos[$i] ?? 'Campanha da semana',
                'descricao' => 'Condição por tempo limitado para quem compra pela Facilit Saúde.', 'condicoes' => 'Atendimento com hora marcada, de segunda a sexta.', 'inicio' => date('Y-m-d 00:00:00'), 'fim' => date('Y-m-d 23:59:59', strtotime('+15 days')),
                'status' => 'aprovada', 'publicada_em' => now(), 'created_at' => now()]);
            foreach (DB::all('SELECT * FROM offers WHERE clinic_id = ? ORDER BY id LIMIT 2', [$cid]) as $o) {
                DB::insert('campaign_items', ['campaign_id' => $id, 'offer_id' => $o['id'], 'preco_regular' => $o['preco_cheio'], 'preco_promo' => round($o['preco'] * 0.85, 2), 'quantidade' => 20]);
            }
            Campanhas::historico($id, 'criada');
        }
    }

    /** Pacientes, pedidos realizados e avaliações de exemplo (para a vitrine não começar vazia). */
    private static function seedDemoReviews(array $clinicIds): void
    {
        $nomes = ['João Batista', 'Francisca Lima', 'Antônio Sousa', 'Raimunda Costa', 'Pedro Holanda', 'Luciana Freitas', 'Marcos Viana', 'Patrícia Rocha'];
        $comentarios = [
            [5, 5, 5, 5, 'Atendimento rápido e muito educado. O resultado saiu antes do prazo.', 'Obrigado pela confiança! Esperamos você de volta.'],
            [5, 4, 5, 5, 'Clínica limpa e organizada. Esperei uns 15 minutos, mas valeu a pena pelo preço.', null],
            [4, 3, 4, 4, 'Bom atendimento, só atrasou um pouco no dia.', 'Pedimos desculpas pelo atraso, já reforçamos a equipe da recepção.'],
            [5, 5, 4, 5, 'O médico explicou tudo com calma. Recomendo.', null],
            [3, 2, 4, 3, 'Preço ótimo, mas a recepção estava cheia e demorou.', 'Agradecemos o retorno. Abrimos novos horários pela manhã para diminuir a espera.'],
            [5, 5, 5, 4, 'Fiz o check-up completo e economizei muito.', null],
        ];
        $senha = password_hash('paciente123', PASSWORD_DEFAULT);
        $users = [];
        foreach ($nomes as $k => $n) {
            $users[] = DB::insert('users', ['role' => 'cliente', 'nome' => $n, 'email' => 'paciente' . ($k + 10) . '@demo.com',
                'password_hash' => $senha, 'ativo' => 1, 'created_at' => now()]);
        }
        $k = 0;
        foreach ($clinicIds as $ci => $cid) {
            $offers = DB::all('SELECT * FROM offers WHERE clinic_id = ? LIMIT 3', [$cid]);
            $qtd = [4, 3, 5, 3, 4][$ci] ?? 3;
            for ($j = 0; $j < $qtd; $j++, $k++) {
                $of = $offers[$j % count($offers)];
                [$a, $p, $l, $g, $txt, $resp] = $comentarios[$k % count($comentarios)];
                $dia = date('Y-m-d H:i:s', strtotime('-' . (5 + $k * 3) . ' days'));
                $pct = 15.0; $com = round($of['preco'] * $pct / 100, 2);
                $oid = DB::insert('orders', [
                    'codigo' => 'FSDEMO' . str_pad((string)$k, 4, '0', STR_PAD_LEFT), 'user_id' => $users[$k % count($users)], 'clinic_id' => $cid,
                    'status' => 'realizado', 'subtotal' => $of['preco'], 'total' => $of['preco'], 'commission_pct' => $pct,
                    'commission_value' => $com, 'clinic_value' => $of['preco'] - $com, 'gateway' => 'demo', 'forma_pagamento' => 'pix',
                    'voucher' => random_code(8), 'created_at' => $dia, 'paid_at' => $dia, 'confirmed_at' => $dia, 'done_at' => $dia,
                ]);
                DB::insert('order_items', ['order_id' => $oid, 'offer_id' => $of['id'], 'titulo' => $of['titulo'], 'quantidade' => 1,
                    'preco_unit' => $of['preco'], 'preco_cheio' => $of['preco_cheio'], 'total' => $of['preco']]);
                DB::insert('reviews', ['order_id' => $oid, 'user_id' => $users[$k % count($users)], 'clinic_id' => $cid,
                    'nota' => round(($a * 2 + $p + $l + $g * 2) / 6, 2), 'nota_atendimento' => $a, 'nota_pontualidade' => $p, 'nota_organizacao' => $g,
                    'nota_limpeza' => $l, 'nota_cordialidade' => $a, 'nota_geral' => $g, 'nota_facilit' => 5, 'recomenda' => $a >= 4 ? 1 : 0, 'comentario' => $txt, 'resposta' => $resp,
                    'respondida_em' => $resp ? $dia : null, 'created_at' => $dia]);
            }
            Reviews::recalc((int)$cid);
        }
    }
}
