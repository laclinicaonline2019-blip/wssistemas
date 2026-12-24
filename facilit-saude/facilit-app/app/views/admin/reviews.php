<div class="cab-pag"><div><h1>Avaliações</h1><p>Ocultar exige um motivo e fica registrado. Nota baixa ou crítica sincera não pode ser escondida.</p></div></div>
<div class="tabela-wrap"><table class="tabela">
  <thead><tr><th>Data</th><th>Clínica</th><th>Paciente</th><th class="num">Nota</th><th>Comentário e resposta</th><th></th></tr></thead><tbody>
  <?php foreach ($list as $r): ?>
    <tr style="<?= $r['oculta'] ? 'opacity:.55' : '' ?>"><td class="small"><?= date_br($r['created_at'], false) ?><br><a href="<?= url('admin/pedidos/' . $r['order_id']) ?>"><?= e($r['codigo']) ?></a></td><td><?= e($r['clinica']) ?></td><td><?= e($r['nome']) ?></td>
      <td class="num"><strong><?= number_format((float)$r['nota'], 1, ',', '') ?></strong></td>
      <td class="small" style="max-width:420px"><?= e($r['comentario'] ?: '—') ?><?php if ($r['resposta']): ?><div class="resposta" style="margin-top:6px"><?= e($r['resposta']) ?></div><?php endif; ?></td>
      <td><form method="post" action="<?= url('admin/avaliacoes/' . $r['id']) ?>"><?= csrf_field() ?><?php if ($r['oculta']): ?><p class="small" style="margin:0 0 6px"><?= e($r['motivo_oculta']) ?></p><?php else: ?><select name="motivo" required aria-label="Motivo" style="margin-bottom:6px;min-width:170px"><option value="">Motivo</option><?php foreach (Reviews::motivos() as $mk => $ml): ?><option value="<?= $mk ?>"><?= e($ml) ?></option><?php endforeach; ?></select><?php endif; ?><button class="btn btn-linha btn-sm"><?= $r['oculta'] ? 'Mostrar' : 'Ocultar' ?></button></form></td></tr>
  <?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="6" class="vazio">Nenhuma avaliação.</td></tr><?php endif; ?>
  </tbody></table></div>
