<?php /** Campos da clínica ou filial. @var array|null $c ; bool $novoCnpj */
$v = fn(string $k) => e((string)old($k, $c[$k] ?? ''));
$i = function (string $k, string $r, string $x = '', string $s = '') use ($v) { ?><div class="campo"<?= $s ? ' style="' . $s . '"' : '' ?>><label for="cf-<?= $k ?>"><?= $r ?></label><input id="cf-<?= $k ?>" name="<?= $k ?>" value="<?= $v($k) ?>" <?= $x ?>></div><?php }; ?>
<div class="caixa"><h2>Dados</h2><div class="grid-2">
  <?php $i('nome', 'Nome fantasia', 'required maxlength="150"'); $i('razao_social', 'Razão social', 'maxlength="190"');
  if ($novoCnpj) $i('cnpj', 'CNPJ', 'required data-mask="cnpj" inputmode="numeric"');
  $i('email', 'E-mail da clínica', 'type="email" maxlength="190"'); $i('telefone', 'Telefone', 'type="tel" data-mask="tel"'); $i('whatsapp', 'WhatsApp', 'type="tel" data-mask="tel"');
  $i('responsavel_tecnico', 'Responsável técnico', 'required maxlength="150"'); $i('registro_conselho', 'Registro no conselho', 'maxlength="60" placeholder="CRM-AL 12345"'); ?></div>
  <div class="campo"><label for="cf-descricao">Sobre a clínica</label><textarea id="cf-descricao" name="descricao" maxlength="1500"><?= $v('descricao') ?></textarea></div></div>
<div class="caixa"><h2>Endereço</h2><div class="grid-3">
  <?php $i('cep', 'CEP', 'data-mask="cep" data-cep inputmode="numeric"'); $i('endereco', 'Rua ou avenida', 'required maxlength="190"', 'grid-column:span 2'); $i('numero', 'Número', 'required maxlength="20"'); $i('complemento', 'Complemento', 'maxlength="100"', 'grid-column:span 2'); $i('bairro', 'Bairro', 'required maxlength="100"'); $i('cidade', 'Cidade', 'required maxlength="100"'); $i('uf', 'UF', 'required maxlength="2"'); ?></div></div>
<div class="caixa"><h2>Horário</h2><?php partial('hours_fields', ['json' => $c['horarios'] ?? '']); ?>
  <div class="campo"><label for="cf-horario">Observação sobre o horário (opcional)</label><textarea id="cf-horario" name="horario" maxlength="1000" placeholder="Coleta só até as 10h"><?= $v('horario') ?></textarea></div></div>
