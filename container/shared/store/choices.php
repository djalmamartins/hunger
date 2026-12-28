<?php
/** Escolhas do produto: grupos com regra. Sem $g, desenha o modelo que o painel.js copia. */
use Source\Catalog\Choices;
use Source\Support\Icon;

$option = function (string $name, ?object $o) use ($gain, $m): void { ?>
<div class="opt" data-option><input type="hidden" name="<?= $name ?>[id]" value="<?= (int)($o->id ?? 0) ?>"><label>Opção<input name="<?= $name ?>[name]" data-name maxlength="80" value="<?= $this->e($o->name ?? '') ?>"></label><label>Preço<input name="<?= $name ?>[price]"<?= $gain ?> data-price data-suggest inputmode="decimal" placeholder="0,00" value="<?= $m($o->price ?? null) ?>"></label><label class="check"><input type="checkbox" name="<?= $name ?>[available]" value="1"<?= !$o || (int)$o->available ? ' checked' : '' ?>>À venda</label><button class="x" type="button" data-drop aria-label="Remover opção"><?= Icon::svg('close', 18) ?></button></div>
<?php };
$group = function (string $k, ?object $g) use ($option): void { $n = "groups[{$k}]"; $split = ($g->pricing ?? 'sum') !== 'sum'; ?>
<fieldset class="group" data-group="<?= $k ?>"><input type="hidden" name="<?= $n ?>[id]" value="<?= (int)($g->id ?? 0) ?>"><div class="group-top"><label>Nome do grupo<input name="<?= $n ?>[name]" data-title maxlength="80" value="<?= $this->e($g->name ?? '') ?>"></label><button class="btn btn-sm btn-line" type="button" data-drop-group>Remover grupo</button></div>
<div class="group-rule"><label>Mínimo de escolhas<input name="<?= $n ?>[min]" data-min inputmode="numeric" maxlength="2" value="<?= (int)($g->min_choices ?? 0) ?>"></label><label>Máximo de escolhas<input name="<?= $n ?>[max]" data-max inputmode="numeric" maxlength="2" placeholder="sem limite" value="<?= $this->e((string)($g->max_choices ?? '')) ?>"></label><label>Como cobrar<select name="<?= $n ?>[pricing]" data-pricing><?php foreach (Choices::PRICING as $v => $label): ?><option value="<?= $v ?>"<?= ($g->pricing ?? 'sum') === $v ? ' selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label></div>
<p class="muted" data-rule></p>
<div data-options><?php foreach ($g->options ?? [] as $i => $o) { $option("{$n}[options][{$i}]", $o); } ?></div><button class="btn btn-sm btn-soft" type="button" data-more>Mais uma opção</button></fieldset>
<?php }; ?>
<section class="groups" data-groups><h2>Escolhas do cliente</h2><p class="muted">Tamanho, sabores e adicionais. Se o preço muda conforme o tamanho ou o sabor, deixe o preço de venda em 0 e ponha o preço em cada opção.</p>
<div data-list><?php foreach ($p->groups ?? [] as $i => $g) { $group((string)$i, $g); } ?></div>
<p><b>Adicionar um grupo</b></p><p class="acts"><button class="btn btn-sm btn-soft" type="button" data-new="size">Tamanho</button><button class="btn btn-sm btn-soft" type="button" data-new="limit">Escolha até 3</button><button class="btn btn-sm btn-soft" type="button" data-new="split">Pizza meio a meio</button><button class="btn btn-sm btn-soft" type="button" data-new="free">Adicionais livres</button></p>
<template data-group-model><?php $group('__G__', null); ?></template><template data-option-model><?php $option('groups[__G__][options][__O__]', null); ?></template></section>
