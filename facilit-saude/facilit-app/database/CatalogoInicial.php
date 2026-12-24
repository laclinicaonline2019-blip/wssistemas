<?php
declare(strict_types=1);

/**
 * Categorias e procedimentos que o catálogo mestre traz de fábrica.
 * Só acrescenta o que falta: nada que o administrador mudou é sobrescrito.
 */
final class CatalogoInicial
{
    private const AV = 'Procedimento sujeito a avaliação profissional prévia. A indicação, o plano de tratamento e o valor final dependem da avaliação.';
    private const HAB = 'Realizado somente por profissional habilitado no conselho da categoria. O resultado varia de pessoa para pessoa.';

    /** slug => [nome, ícone, descrição, ordem, sinônimos, opções] */
    private const CATEGORIAS = [
        'consultas'            => ['Consultas médicas', 'stethoscope', 'Consultas com médicos especialistas', 1, 'medico, médico, doutor, especialista, consulta', []],
        'exames-laboratoriais' => ['Exames laboratoriais', 'flask', 'Hemograma, glicemia, colesterol e mais', 2, 'exame de sangue, laboratorio, sangue, urina', []],
        'pacotes-de-exames'    => ['Pacotes de exames', 'package', 'Check-ups completos com preço fechado', 3, 'check-up, checkup, check up, combo', []],
        'raio-x'               => ['Raio-X', 'bone', 'Radiografias digitais', 4, 'rx, radiografia, raio x, raios x', []],
        'tomografia'           => ['Tomografia', 'scan', 'Tomografia computadorizada', 5, 'tc, tomo, tomografia computadorizada', []],
        'ultrassonografia'     => ['Ultrassonografia', 'wave', 'Ultrassom geral, obstétrico e doppler', 6, 'ultrassom, usg, ultra som, ecografia', []],
        'exame-toxicologico'   => ['Exames toxicológicos', 'shield', 'Toxicológico para CNH e concursos', 7, 'toxicologico, cnh, detran, larga janela', []],
        'eletrocardiograma'    => ['Eletrocardiograma', 'heart', 'Eletro, holter e MAPA', 8, 'ecg, eletro, exame do coracao', []],
        'fisioterapia'         => ['Fisioterapia', 'user', 'Avaliação, reabilitação, RPG e sessões', 9, 'fisio, reabilitacao, fisioterapeuta', ['aviso' => 'Atendimento por fisioterapeuta com registro no CREFITO.']],
        'odontologia'          => ['Odontologia', 'tooth', 'Dentista: avaliação, limpeza, canal e mais', 10, 'dentista, dente, dental, odonto', ['requer_avaliacao' => 1, 'exige_habilitacao' => 1, 'permite_campanha' => 0, 'aviso' => self::AV . ' Atendimento por cirurgião-dentista com registro no CRO.']],
        'estetica'             => ['Estética', 'sparkle', 'Cuidados faciais e corporais', 11, 'beleza, esteticista, harmonizacao', ['requer_avaliacao' => 1, 'exige_habilitacao' => 1, 'permite_campanha' => 0, 'aviso' => self::HAB]],
    ];

    /** Nomes com que estas categorias podem já existir em instalações antigas. */
    private const APELIDOS = ['consultas' => ['consultas-medicas'], 'exame-toxicologico' => ['exames-toxicologicos', 'toxicologico'], 'odontologia' => ['dentista', 'odonto'], 'fisioterapia' => ['fisio'], 'estetica' => ['estetica-facial']];

    /** categoria => [[nome, sinônimos, preparo?, opções?], ...] */
    private const PROCEDIMENTOS = [
        'consultas' => [
            ['Consulta com Clínico Geral', 'clinico geral, clinica geral, medico geral'], ['Consulta Cardiológica', 'cardiologista, coracao, consulta com cardiologista'],
            ['Consulta Dermatológica', 'dermatologista, pele, consulta com dermatologista'], ['Consulta Ginecológica', 'ginecologista, gineco, consulta com ginecologista'],
            ['Consulta Pediátrica', 'pediatra, crianca, consulta com pediatra'], ['Consulta Ortopédica', 'ortopedista, osso, consulta com ortopedista'],
            ['Consulta Oftalmológica', 'oftalmologista, oculista, olho, vista, consulta com oftalmologista'], ['Consulta Neurológica', 'neurologista, neuro, consulta com neurologista'],
            ['Consulta Urológica', 'urologista, prostata, consulta com urologista'], ['Consulta Psiquiátrica', 'psiquiatra, consulta com psiquiatra'],
            ['Consulta Endocrinológica', 'endocrinologista, endocrino, tireoide, consulta com endocrinologista'], ['Consulta com Otorrinolaringologista', 'otorrino, ouvido, garganta'],
            ['Consulta com Gastroenterologista', 'gastro, estomago'],
        ],
        'exames-laboratoriais' => [
            ['Hemograma Completo', 'hemograma, exame de sangue completo, sangue', 'Não precisa de jejum.'], ['Glicemia em Jejum', 'glicose, acucar no sangue, glicemia, diabetes', 'Jejum de 8 horas.'],
            ['Hemoglobina Glicada', 'hba1c, glicada'], ['Colesterol Total e Frações', 'colesterol, lipidograma, hdl, ldl', 'Jejum conforme orientação do laboratório.'],
            ['Triglicerídeos', 'triglicerides'], ['TSH e T4 Livre', 'tsh, t4, tireoide, hormonio da tireoide'], ['Ureia e Creatinina', 'ureia, creatinina, funcao renal, rim'],
            ['TGO e TGP', 'tgo, tgp, figado, funcao hepatica'], ['Urina Tipo 1', 'eas, sumario de urina, exame de urina, urina'], ['Parasitológico de Fezes', 'fezes, epf, parasitologico'],
            ['Beta HCG', 'gravidez, teste de gravidez, bhcg'], ['PSA Total e Livre', 'psa, prostata'], ['Vitamina D', '25 hidroxivitamina d'], ['Vitamina B12', 'b12'], ['Ferritina', 'ferro'],
        ],
        'raio-x' => [['Raio-X de Tórax', 'rx torax, radiografia do torax, pulmao, raio-x de torax pa e perfil'], ['Raio-X de Coluna Lombar', 'rx lombar, coluna'], ['Raio-X de Joelho', 'rx joelho'], ['Raio-X de Mão e Punho', 'rx mao, rx punho'],
            ['Raio-X dos Seios da Face', 'sinusite, rx face'], ['Raio-X Panorâmico Odontológico', 'panoramica, raio x da boca']],
        'tomografia' => [['Tomografia de Crânio', 'tc cranio, cabeca'], ['Tomografia de Tórax', 'tc torax, pulmao'], ['Tomografia de Abdome Total', 'tc abdome, barriga'], ['Tomografia dos Seios da Face', 'tc face, sinusite'], ['Tomografia de Coluna Lombar', 'tc coluna']],
        'ultrassonografia' => [['Ultrassom de Abdome Total', 'usg abdome, barriga', 'Jejum de 8 horas.'], ['Ultrassom Obstétrico', 'gravidez, bebe, gestacao, usg obstetrica'], ['Ultrassom de Mamas', 'usg mama, mama'], ['Ultrassom Transvaginal', 'usg transvaginal, endovaginal'],
            ['Ultrassom de Tireoide', 'usg tireoide'], ['Ultrassom de Próstata', 'usg prostata'], ['Ultrassom Morfológico', 'morfologica, gestacao'], ['Doppler Venoso de Membros Inferiores', 'doppler, varizes, perna']],
        'exame-toxicologico' => [['Exame Toxicológico para CNH', 'toxicologico cnh c d e, detran, motorista', 'Coleta de cabelo ou pelo. Leve documento com foto.'], ['Exame Toxicológico para Concurso', 'concurso, edital'], ['Exame Toxicológico CLT', 'admissional, empresa, caged']],
        'eletrocardiograma' => [['Eletrocardiograma com Laudo', 'ecg, eletro, eletrocardiograma'], ['Holter 24 horas', 'holter'], ['MAPA 24 horas', 'mapa, pressao 24 horas'], ['Teste Ergométrico', 'esteira, ergometrico'], ['Ecocardiograma', 'eco, ecocardio, ultrassom do coracao']],
        'fisioterapia' => [['Avaliação Fisioterapêutica', 'avaliacao fisio, avaliacao de fisioterapia'], ['Fisioterapia Ortopédica', 'fisio coluna, fisio joelho, traumato'], ['Fisioterapia Esportiva', 'atleta, lesao esportiva'], ['Fisioterapia Respiratória', 'fisio pulmao'],
            ['Fisioterapia Neurológica', 'avc, neurofuncional'], ['Reeducação Postural Global (RPG)', 'rpg, postura, reeducacao postural'], ['Sessão Individual de Fisioterapia', 'sessao de fisioterapia, sessao fisio'], ['Pacote de Sessões de Fisioterapia', '10 sessoes de fisioterapia, pacote fisio']],
        'odontologia' => [['Avaliação Odontológica', 'avaliacao dentista, consulta dentista, consulta odontologica', null, ['requer_avaliacao' => 0]], ['Limpeza Dental (Profilaxia)', 'limpeza de dente, profilaxia, tartaro'], ['Restauração Dentária', 'obturacao, carie, restauracao'],
            ['Tratamento de Canal', 'canal, endodontia, tratamento de canal dentario'], ['Extração Dentária', 'arrancar dente, siso, exodontia'], ['Prótese Dentária', 'dentadura, coroa, ponte, protese'], ['Implante Dentário', 'implante, pino'],
            ['Aparelho Ortodôntico', 'ortodontia, aparelho, manutencao de aparelho'], ['Clareamento Dental', 'clareamento, branqueamento']],
        'estetica' => [['Limpeza de Pele', 'limpeza facial, cravo', null, ['exige_habilitacao' => 0]], ['Drenagem Linfática', 'drenagem', null, ['exige_habilitacao' => 0]], ['Depilação a Laser', 'laser, depilacao'], ['Peeling', 'peeling quimico'], ['Microagulhamento', 'dermaroller'],
            ['Tratamento Facial', 'tratamentos faciais, hidratacao facial, revitalizacao'], ['Tratamento Corporal', 'tratamentos corporais, gordura localizada, celulite'], ['Harmonização Facial', 'preenchimento, harmonizacao'],
            ['Toxina Botulínica', 'botox, toxina, rugas', null, ['aviso' => 'Medicamento de prescrição e aplicação exclusivas de profissional habilitado. ' . self::AV]], ['Pacote Estético', 'pacote de estetica, sessoes de estetica']],
    ];

    public static function instalar(): void
    {
        foreach (self::CATEGORIAS as $slug => [$nome, $icone, $desc, $ordem, $sin, $op]) {
            $c = null;
            foreach ([$slug, ...(self::APELIDOS[$slug] ?? [])] as $s) if ($c = DB::one('SELECT * FROM categories WHERE slug = ?', [$s])) break;
            if (!$c) {
                DB::insert('categories', $op + ['nome' => $nome, 'slug' => $slug, 'icone' => $icone, 'descricao' => $desc, 'ordem' => $ordem, 'sinonimos' => $sin, 'destaque' => 1, 'ativo' => 1, 'created_at' => now()]);
                continue;
            }
            if ($c['sinonimos'] !== null) continue; // já passou por aqui; o que o administrador mudou fica como está
            $d = ['sinonimos' => $sin, 'destaque' => 1] + array_diff_key($op, ['permite_campanha' => 1]);
            if (in_array($c['nome'], ['Consultas', 'Exame toxicológico'], true)) $d['nome'] = $nome;
            if (isset($op['permite_campanha']) && !DB::value('SELECT COUNT(*) FROM campaign_items i JOIN offers o ON o.id = i.offer_id WHERE o.category_id = ?', [$c['id']])) $d['permite_campanha'] = $op['permite_campanha'];
            if ($c['icone'] === 'tag' || !$c['icone']) $d['icone'] = $icone;
            DB::update('categories', $d, 'id = :id', ['id' => $c['id']]);
        }
        foreach (self::PROCEDIMENTOS as $slug => $lista) {
            $cat = null;
            foreach ([$slug, ...(self::APELIDOS[$slug] ?? [])] as $s) if ($cat = DB::one('SELECT * FROM categories WHERE slug = ?', [$s])) break;
            foreach ($lista as $i => $p) {
                $chave = Procedimentos::chave($p[0]);
                if (DB::value('SELECT COUNT(*) FROM procedures WHERE chave = ?', [$chave])) continue;
                DB::insert('procedures', ($p[3] ?? []) + ['category_id' => $cat['id'], 'nome' => $p[0], 'slug' => Procedimentos::slugLivre($p[0]), 'chave' => $chave, 'sinonimos' => $p[1] ?? null, 'preparo' => $p[2] ?? null,
                    'requer_avaliacao' => (int)$cat['requer_avaliacao'], 'exige_habilitacao' => (int)$cat['exige_habilitacao'], 'permite_campanha' => (int)$cat['permite_campanha'], 'aviso' => $cat['aviso'], 'ordem' => $i + 1, 'status' => 'aprovado', 'created_at' => now()]);
            }
        }
        if (!DB::value("SELECT COUNT(*) FROM banners WHERE tipo = 'whatsapp'")) {
            DB::insert('banners', ['tipo' => 'whatsapp', 'titulo' => 'Seu melhor orçamento com a nossa equipe!',
                'descricao' => 'Envie seu pedido de exames, lista de procedimentos ou solicitação pelo WhatsApp. Nossa equipe pesquisa os melhores preços disponíveis entre nossos parceiros para ajudar você a economizar.',
                'botao' => 'Solicitar orçamento pelo WhatsApp', 'mensagem' => 'Olá! Quero um orçamento. Vou enviar meu pedido de exames ou a lista de procedimentos.', 'horario' => 'Segunda a sexta, das 8h às 18h', 'ordem' => 1, 'ativo' => 1, 'created_at' => now()]);
        }
    }
}
