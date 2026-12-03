<?php

/*
| Ajuda e tutoriais (Fase 21). Os vídeos são cadastrados pelo Super Admin em Plataforma → Tutoriais
| e aparecem para todas as clínicas em "Ajuda e tutoriais". Cada vídeo pode ser ligado a uma TELA:
| o botão "Ajuda" do topo abre direto os vídeos da tela em que o usuário está.
|
| screens: chave => [rótulo, padrões de nome de rota que pertencem à tela]
*/

return [
    'screens' => [
        'primeiros-passos' => ['Primeiros passos', []],
        'dashboard' => ['Dashboard', ['home']],
        'pacientes' => ['Pacientes', ['patients.*']],
        'agenda' => ['Agenda', ['agenda.*', 'schedule.*', 'rooms.*']],
        'fila' => ['Fila e senhas', ['queue.*']],
        'medicos' => ['Médicos e especialidades', ['doctors.*', 'specialties.*']],
        'atendimento' => ['Atendimento e prontuário', ['workspace', 'encounters.*', 'triage.*']],
        'documentos' => ['Documentos (receitas, atestados, exames)', ['documents.*', 'medications.*']],
        'caixa' => ['Caixa', ['cash.*']],
        'financeiro' => ['Financeiro', ['finance.*', 'receivables.*', 'payables.*', 'transactions.*', 'charges.*']],
        'repasses' => ['Repasses e fechamento médico', ['splits.*', 'closings.*']],
        'conciliacao' => ['Conciliação bancária', ['bank.*']],
        'relatorios' => ['Relatórios', ['reports.*']],
        'convenios' => ['Convênios e TISS', ['insurers.*', 'procedures.*', 'authorizations.*', 'guides.*', 'batches.*']],
        'whatsapp' => ['WhatsApp e conversas', ['messaging.*', 'notifications.*']],
        'ia' => ['Atendimento com IA', ['ai.*']],
        'pagamentos' => ['Pagamentos online', ['gateways.*']],
        'portal' => ['Portal do paciente', ['portal_access.*']],
        'usuarios' => ['Usuários, perfis e segurança', ['users.*', 'roles.*', 'security.*', 'audit.*', 'account.*']],
        'configuracoes' => ['Configurações e filiais', ['company.*', 'branches.*']],
        'assinatura' => ['Assinatura', ['billing.*']],
    ],
];
