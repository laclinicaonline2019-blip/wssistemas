<div class="cab-pag"><div><h1>Avisos e auditoria</h1><p>Avisos recebidos dos gateways e a trilha de ações sensíveis (logins, bloqueios, mudanças do admin).</p></div></div>
<h2>Trilha de auditoria</h2>
<div class="tabela-wrap" style="margin-bottom:24px"><table class="tabela">
  <thead><tr><th>Quando</th><th>Ação</th><th>Usuário</th><th>Alvo</th><th>IP</th><th>Detalhes</th></tr></thead><tbody>
  <?php foreach ($audit as $a): ?><tr><td class="small"><?= date_br($a['created_at']) ?></td><td><strong class="small"><?= e($a['acao']) ?></strong></td><td class="small"><?= e($a['email'] ?? '—') ?></td>
    <td class="small"><?= e(trim($a['alvo_tipo'] . ' ' . $a['alvo_id'])) ?></td><td class="small"><?= e($a['ip']) ?></td><td class="small" style="max-width:320px;word-break:break-all"><?= e(mb_substr((string)$a['dados'], 0, 200)) ?></td></tr><?php endforeach; ?>
  <?php if (!$audit): ?><tr><td colspan="6" class="vazio">Sem registros.</td></tr><?php endif; ?>
  </tbody></table></div>
<h2>Avisos dos gateways</h2><p class="small muted">Reprocessar consulta a situação atual no gateway e corrige o pedido, sem repetir voucher nem repasse.</p>
<div class="tabela-wrap"><table class="tabela">
  <thead><tr><th>Quando</th><th>Gateway</th><th>Evento</th><th>Referência</th><th>Pedido</th><th>Resultado</th><th></th></tr></thead><tbody>
  <?php foreach ($list as $ev): ?><tr><td class="small"><?= date_br($ev['created_at']) ?></td><td><?= e(gateway_label($ev['gateway'])) ?></td><td class="small"><?= e($ev['evento']) ?></td><td class="small"><?= e($ev['referencia']) ?></td>
    <td><?= $ev['order_id'] ? '<a href="' . url('admin/pedidos/' . $ev['order_id']) . '">ver</a>' : '—' ?></td><td class="small"><?= e($ev['resultado']) ?></td><td><?php if ($ev['gateway'] === 'asaas' && $ev['referencia']): ?><form method="post" action="<?= url('admin/eventos/' . $ev['id']) ?>"><?= csrf_field() ?><button class="btn btn-linha btn-sm">Reprocessar</button></form><?php endif; ?></td></tr><?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="7" class="vazio">Nenhum aviso recebido ainda.</td></tr><?php endif; ?>
  </tbody></table></div>
