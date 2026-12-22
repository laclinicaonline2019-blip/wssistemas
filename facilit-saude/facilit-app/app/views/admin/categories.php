<div class="cab-pag"><div><h1>Serviços (categorias)</h1><p>Comissão em branco = padrão da plataforma (<?= pct($padrao) ?>). Mudanças avisam as clínicas que vendem o serviço.</p></div>
  <a class="btn btn-linha" href="<?= url('admin/comissoes') ?>">Mudar a comissão padrão</a></div>
<div class="tabela-wrap"><table class="tabela">
  <thead><tr><th>Serviço</th><th>Ícone</th><th>Ordem</th><th>Comissão / vigência</th><th>Ativo</th><th class="num">Ofertas</th><th></th></tr></thead><tbody>
  <?php foreach ($cats as $c): ?>
  <tr><td colspan="7" style="padding:0">
    <form method="post" action="<?= url('admin/categorias') ?>" style="display:grid;grid-template-columns:2fr 1fr .6fr 2fr .5fr .5fr auto;gap:8px;align-items:center;padding:10px 14px">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $c['id'] ?>">
      <div><input name="nome" value="<?= e($c['nome']) ?>" aria-label="Nome"><?php if ($c['clinica_criadora']): ?><div class="small muted">criado por <?= e($c['clinica_criadora']) ?> em <?= date_br($c['created_at'], false) ?></div><?php endif; ?></div>
      <input name="icone" value="<?= e($c['icone']) ?>" aria-label="Ícone" title="stethoscope, flask, package, bone, scan, wave, shield, heart, magnet, syringe, tag">
      <input name="ordem" type="number" value="<?= (int)$c['ordem'] ?>" aria-label="Ordem">
      <div style="display:flex;gap:6px"><input name="commission_pct" inputmode="decimal" placeholder="<?= e(pct($padrao)) ?>" value="<?= $c['commission_pct'] !== null ? e(number_format((float)$c['commission_pct'], 2, ',', '')) : '' ?>" aria-label="Comissão" style="width:90px">
        <input type="date" name="vigencia" value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>" aria-label="Vigência"></div>
      <label class="check" style="margin:0"><input type="checkbox" name="ativo" value="1" <?= $c['ativo'] ? 'checked' : '' ?>></label>
      <span class="num"><?= (int)$c['ofertas'] ?></span>
      <button class="btn btn-linha btn-sm">Salvar</button>
    </form></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>

<form class="caixa" method="post" action="<?= url('admin/categorias') ?>" style="margin-top:16px;max-width:640px">
  <?= csrf_field() ?><h3>Novo serviço</h3>
  <div class="grid-3">
    <div class="campo" style="grid-column:span 2"><label for="nn">Nome</label><input id="nn" name="nome" required></div>
    <div class="campo"><label for="nc">Comissão (%)</label><input id="nc" name="commission_pct" inputmode="decimal" placeholder="<?= e(pct($padrao)) ?>"></div>
  </div>
  <input type="hidden" name="ativo" value="1"><input type="hidden" name="icone" value="tag"><input type="hidden" name="ordem" value="50">
  <button class="btn">Criar serviço</button>
</form>

<h2 id="especialidades" style="margin-top:28px">Especialidades médicas</h2>
<div class="caixa">
  <div class="chips">
    <?php foreach ($esps as $s): ?>
      <form method="post" action="<?= url('admin/especialidades') ?>" class="chip" style="<?= $s['ativo'] ? '' : 'opacity:.5' ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $s['id'] ?>"><input type="hidden" name="ativo" value="<?= $s['ativo'] ? '' : '1' ?>">
        <?= e($s['nome']) ?> <button class="btn btn-linha btn-sm" style="padding:2px 8px" title="<?= $s['ativo'] ? 'Desativar' : 'Ativar' ?>"><?= $s['ativo'] ? '×' : '+' ?></button></form>
    <?php endforeach; ?>
  </div>
  <form method="post" action="<?= url('admin/especialidades') ?>" style="display:flex;gap:8px;max-width:420px"><?= csrf_field() ?><input name="nome" placeholder="Nova especialidade" required aria-label="Nova especialidade"><button class="btn btn-sm">Adicionar</button></form>
</div>
