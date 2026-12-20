<?php
/**
 * Grup de caselles (selecció múltiple) dins d'un fieldset amb llegenda.
 *
 * @var string $name Nom del camp (s'envia com a name[])
 * @var string $legend
 * @var array<string, string> $options valor => etiqueta
 * @var list<string> $selected
 * @var string|null $help
 */
$id = 'camp-' . $name;
$error = field_error($name);
$selected = array_map('strval', $selected ?? []);
?>
<fieldset class="fieldset"<?php if (!empty($help) || $error): ?> aria-describedby="<?= e(trim((!empty($help) ? $id . '-ajuda ' : '') . ($error ? $id . '-error' : ''))) ?>"<?php endif; ?>>
  <legend class="field-label"><?= e($legend) ?></legend>
  <?php if (!empty($help)): ?><p class="field-help -mt-1 mb-2" id="<?= e($id) ?>-ajuda"><?= e($help) ?></p><?php endif; ?>
  <div class="check-grid">
    <?php foreach ($options as $optValue => $optLabel): $cid = $id . '-' . $optValue; ?>
      <div class="check">
        <input type="checkbox" id="<?= e($cid) ?>" name="<?= e($name) ?>[]" value="<?= e($optValue) ?>"<?= in_array((string) $optValue, $selected, true) ? ' checked' : '' ?>>
        <label for="<?= e($cid) ?>"><?= e($optLabel) ?></label>
      </div>
    <?php endforeach; ?>
  </div>
  <?php if ($error): ?><p class="field-error" id="<?= e($id) ?>-error"><?= e($error) ?></p><?php endif; ?>
</fieldset>
