<div class="cab-pag"><div><h1>Equipe</h1><p>Pessoas com acesso ao painel de <?= e($c['nome']) ?>. Cada funcionário vê só as áreas e unidades marcadas.</p></div></div>
<?php partial('team_box', ['equipe' => $equipe, 'acao' => 'painel/equipe', 'unidades' => array_map(fn($u) => $u + ['atual' => (int)$u['id'] === (int)$c['id']], array_filter($unidades, fn($u) => $u['papel'] === 'responsavel'))]); ?>
