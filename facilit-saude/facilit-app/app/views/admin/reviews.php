<div class="cab-pag"><div><h1>Avaliações</h1><p>Oculte só avaliações com ofensas, dados pessoais ou conteúdo falso. Ocultar recalcula as estrelas da clínica.</p></div></div>
<div class="tabela-wrap"><table class="tabela">
  <thead><tr><th>Data</th><th>Clínica</th><th>Paciente</th><th class="num">Nota</th><th>Comentário e resposta</th><th></th></tr></thead><tbody>
  <?php foreach ($list as $r): ?>
    <tr style="<?= $r['oculta'] ? 'opacity:.55' : '' ?>"><td class="small"><?= date_br($r['created_at'], false) ?><br><a href="<?= url('admin/pedidos/' . $r['order_id']) ?>"><?= e($r['codigo']) ?></a></td><td><?= e($r['clinica']) ?></td><td><?= e($r['nome']) ?></td>
      <td class="num"><strong><?= number_format((float)$r['nota'], 1, ',', '') ?></strong></td>
      <td class="small" style="max-width:420px"><?= e($r['comentario'] ?: '—') ?><?php if ($r['resposta']): ?><div class="resposta" style="margin-top:6px"><?= e($r['resposta']) ?></div><?php endif; ?></td>
      <td><form method="post" action="<?= url('admin/avaliacoes/' . $r['id']) ?>"><?= csrf_field() ?><button class="btn btn-linha btn-sm"><?= $r['oculta'] ? 'Mostrar' : 'Ocultar' ?></button></form></td></tr>
  <?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="6" class="vazio">Nenhuma avaliação.</td></tr><?php endif; ?>
  </tbody></table></div>
