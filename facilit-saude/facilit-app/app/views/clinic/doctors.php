<div class="cab-pag"><div><h1>Profissionais</h1><p>Os pacientes podem buscar pelo nome. O registro no conselho é obrigatório para odontologia, estética e fisioterapia.</p></div></div>
<div class="sacola-layout" style="padding:0">
  <div class="tabela-wrap"><table class="tabela">
    <thead><tr><th>Nome</th><th>Especialidade</th><th>Registro</th><th class="num">Ofertas</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $d): ?>
      <tr style="<?= $d['ativo'] ? '' : 'opacity:.55' ?>"><td><strong><?= e($d['nome']) ?></strong></td><td><?= e($d['especialidade'] ?? '—') ?></td><td class="small"><?= e(trim($d['conselho'] . ' ' . ($d['rqe'] ? 'RQE ' . $d['rqe'] : ''))) ?></td><td class="num"><?= (int)$d['ofertas'] ?></td>
        <td style="white-space:nowrap"><a class="btn btn-linha btn-sm" href="<?= url('painel/medicos', ['editar' => $d['id']]) ?>">Editar</a>
          <form method="post" action="<?= url('painel/medicos/' . $d['id'] . '/alternar') ?>" style="display:inline"><?= csrf_field() ?><button class="btn btn-linha btn-sm"><?= $d['ativo'] ? 'Desativar' : 'Ativar' ?></button></form></td></tr>
    <?php endforeach; ?>
    <?php if (!$list): ?><tr><td colspan="5" class="vazio">Nenhum profissional cadastrado.</td></tr><?php endif; ?>
    </tbody></table></div>
  <form class="caixa" method="post" action="<?= url('painel/medicos/salvar') ?>">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= e($edit['id'] ?? '') ?>">
    <h3><?= $edit ? 'Editar profissional' : 'Adicionar profissional' ?></h3>
    <div class="campo"><label for="nome">Nome</label><input id="nome" name="nome" required value="<?= e($edit['nome'] ?? '') ?>" placeholder="Dra. Ana Ribeiro"></div>
    <div class="campo"><label for="specialty_id">Especialidade</label><select id="specialty_id" name="specialty_id"><option value="">—</option>
      <?php foreach ($esps as $s): ?><option value="<?= $s['id'] ?>" <?= (string)($edit['specialty_id'] ?? '') === (string)$s['id'] ? 'selected' : '' ?>><?= e($s['nome']) ?></option><?php endforeach; ?></select></div>
    <div class="grid-2">
      <div class="campo"><label for="conselho">Conselho e número</label><input id="conselho" name="conselho" value="<?= e($edit['conselho'] ?? '') ?>" placeholder="CRO-AL 12345, CREFITO, CRM"></div>
      <div class="campo"><label for="rqe">RQE</label><input id="rqe" name="rqe" value="<?= e($edit['rqe'] ?? '') ?>"></div>
    </div>
    <div class="campo"><label for="bio">Apresentação</label><textarea id="bio" name="bio"><?= e($edit['bio'] ?? '') ?></textarea></div>
    <button class="btn btn-bloco">Salvar</button>
    <?php if ($edit): ?><p style="text-align:center;margin:10px 0 0"><a href="<?= url('painel/medicos') ?>">Cancelar edição</a></p><?php endif; ?>
  </form>
</div>
