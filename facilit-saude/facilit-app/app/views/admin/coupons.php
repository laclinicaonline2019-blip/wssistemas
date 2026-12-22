<div class="cab-pag"><div><h1>Cupons</h1><p>Cupom pago pela plataforma sai da comissão (nunca passa dela). Cupom pago pela clínica reduz o valor dela.</p></div></div>
<div class="sacola-layout" style="padding:0;grid-template-columns:1fr 360px">
  <div class="tabela-wrap"><table class="tabela">
    <thead><tr><th>Código</th><th>Desconto</th><th>Quem paga</th><th>Regras</th><th class="num">Usos</th><th></th></tr></thead><tbody>
    <?php foreach ($list as $c): ?><tr style="<?= $c['ativo'] ? '' : 'opacity:.55' ?>"><td><strong><?= e($c['codigo']) ?></strong><br><span class="small muted"><?= e($c['descricao']) ?></span></td>
      <td><?= $c['tipo'] === 'pct' ? pct($c['valor']) : money($c['valor']) ?></td><td><?= $c['custeado_por'] === 'plataforma' ? 'Plataforma' : 'Clínica' ?></td>
      <td class="small"><?= $c['minimo'] > 0 ? 'mín. ' . money($c['minimo']) . '<br>' : '' ?><?= $c['primeira_compra'] ? '1ª compra<br>' : '' ?><?= $c['clinica'] ? e($c['clinica']) . '<br>' : '' ?><?= $c['valido_ate'] ? 'até ' . date_br($c['valido_ate'], false) : '' ?></td>
      <td class="num"><?= (int)$c['usos'] ?><?= $c['usos_max'] ? '/' . (int)$c['usos_max'] : '' ?></td>
      <td><form method="post" action="<?= url('admin/cupons') ?>"><?= csrf_field() ?><button class="btn btn-linha btn-sm" name="toggle" value="<?= $c['id'] ?>"><?= $c['ativo'] ? 'Desativar' : 'Ativar' ?></button></form></td></tr><?php endforeach; ?>
    <?php if (!$list): ?><tr><td colspan="6" class="vazio">Nenhum cupom.</td></tr><?php endif; ?>
    </tbody></table></div>
  <form class="caixa" method="post" action="<?= url('admin/cupons') ?>">
    <?= csrf_field() ?><h3>Novo cupom</h3>
    <div class="campo"><label for="cc">Código</label><input id="cc" name="codigo" required style="text-transform:uppercase"></div>
    <div class="campo"><label for="cd">Descrição</label><input id="cd" name="descricao"></div>
    <div class="grid-2">
      <div class="campo"><label for="ct">Tipo</label><select id="ct" name="tipo"><option value="pct">Porcentagem</option><option value="valor">Valor (R$)</option></select></div>
      <div class="campo"><label for="cv">Valor</label><input id="cv" name="valor" inputmode="decimal" required></div>
      <div class="campo"><label for="cm">Pedido mínimo (R$)</label><input id="cm" name="minimo" inputmode="decimal"></div>
      <div class="campo"><label for="cu">Limite de usos</label><input id="cu" name="usos_max" type="number" min="1"></div>
    </div>
    <div class="campo"><label for="cp">Quem paga o desconto</label><select id="cp" name="custeado_por"><option value="plataforma">Plataforma (sai da comissão)</option><option value="clinica">Clínica</option></select></div>
    <div class="campo"><label for="ccl">Só para a clínica</label><select id="ccl" name="clinic_id"><option value="">Todas</option><?php foreach ($clinicas as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['nome']) ?></option><?php endforeach; ?></select></div>
    <div class="campo"><label for="cva">Válido até</label><input id="cva" type="date" name="valido_ate"></div>
    <label class="check campo"><input type="checkbox" name="primeira_compra" value="1"> <span>Só na primeira compra</span></label>
    <button class="btn btn-bloco">Criar cupom</button>
  </form>
</div>
