<div class="cab-pag">
  <div><h1>Olá, <?= e($c['nome']) ?></h1><p>Resumo de <?= strftime_br() ?></p></div>
  <form method="post" action="<?= url('painel/validar-voucher') ?>" style="display:flex;gap:8px;flex-wrap:wrap">
    <?= csrf_field() ?><input name="voucher" placeholder="Código do voucher" maxlength="10" style="width:180px;text-transform:uppercase" aria-label="Código do voucher" required>
    <button class="btn"><?= icon('check') ?>Validar</button>
  </form>
</div>

<?php if ($c['status'] === 'pendente'): ?>
  <div class="flash flash-warn">Sua clínica está em análise. Enquanto isso, deixe tudo pronto: recebimento, procedimentos, fotos e perfil.</div>
<?php elseif ($c['status'] === 'suspensa'): ?>
  <div class="flash flash-erro">Sua clínica está suspensa e não aparece na vitrine.<?= $c['motivo_status'] ? ' Motivo: ' . e($c['motivo_status']) : '' ?></div>
<?php endif; ?>

<?php if ((int)$c['inadimplente']): ?><div class="flash flash-erro"><span>Sua clínica está inadimplente e não recebe novos clientes. <a href="<?= url('painel/fechamentos') ?>">Ver comissões a pagar</a></span></div><?php endif; ?>
<?php $falta = array_filter($checklist, fn($i) => !$i[1]); if ($falta): ?>
<div class="caixa" style="margin-bottom:18px">
  <h3>Para começar a vender</h3>
  <ol class="linha-tempo" style="margin-top:8px">
    <?php foreach ($checklist as [$txt, $ok, $link]): ?>
      <li class="<?= $ok ? 'feito' : '' ?>"><span class="pt"><?= $ok ? icon('check') : '' ?></span><div><?= $link && !$ok ? '<a href="' . url($link) . '">' . e($txt) . '</a>' : e($txt) ?></div></li>
    <?php endforeach; ?>
  </ol>
</div>
<?php endif; ?>

<div class="kpis">
  <a class="kpi destaque" href="<?= url('painel/pedidos') ?>" style="text-decoration:none"><div class="v"><?= $pendentes ?></div><div class="r">pedido<?= $pendentes === 1 ? '' : 's' ?> esperando você aceitar</div></a>
  <div class="kpi"><div class="v"><?= (int)$vendasMes['n'] ?></div><div class="r">vendas neste mês</div></div>
  <?php if (Auth::pode('financeiro')): ?><div class="kpi"><div class="v"><?= money($vendasMes['liquido']) ?></div><div class="r">líquido para a clínica no mês</div></div><?php endif; ?>
  <div class="kpi"><div class="v"><?= (int)$c['rating_count'] ? number_format((float)$c['rating_avg'], 1, ',', '') . ' ★' : '—' ?></div><div class="r"><?= (int)$c['rating_count'] ?> avaliações</div></div>
</div>

<div class="grid-2" style="gap:16px;align-items:start">
  <div class="caixa">
    <h3>Atendimentos de hoje</h3>
    <?php if (!$hoje): ?><p class="muted">Nenhum atendimento agendado para hoje.</p><?php endif; ?>
    <?php foreach ($hoje as $o): ?>
      <a href="<?= url('painel/pedido/' . $o['id']) ?>" class="resumo-linha" style="color:var(--ink)"><span><strong><?= date('H:i', strtotime($o['agendado_para'])) ?></strong> <?= e($o['paciente']) ?></span><span class="muted"><?= e($o['codigo']) ?></span></a>
    <?php endforeach; ?>
    <?php if ($semVaga): ?>
      <h3 style="margin-top:18px">Poucas vagas</h3>
      <?php foreach ($semVaga as $s): ?><p class="small" style="margin:0 0 4px"><a href="<?= url('painel/ofertas/' . $s['id'] . '/editar') ?>"><?= e($s['titulo']) ?></a></p><?php endforeach; ?>
    <?php endif; ?>
  </div>
  <div class="caixa">
    <h3>Avisos</h3>
    <?php if (!$notifs): ?><p class="muted">Nada por aqui.</p><?php endif; ?>
    <?php foreach ($notifs as $n): ?>
      <div class="notif<?= $n['lida_em'] ? '' : ' nova' ?>" style="padding:8px 0"><?= icon($n['tipo'] === 'comissao' ? 'wallet' : ($n['tipo'] === 'avaliacao' ? 'star' : 'bell')) ?>
        <div><a href="<?= url($n['link'] ?: 'painel') ?>"><?= e($n['texto']) ?></a><div class="small muted" style="font-weight:400"><?= date_br($n['created_at']) ?></div></div></div>
    <?php endforeach; ?>
  </div>
</div>
