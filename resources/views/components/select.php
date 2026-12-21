<?php
/**
 * Desplegable amb etiqueta, ajuda i error accessibles.
 *
 * @var string $name
 * @var string $label
 * @var array<string|int, string|array<string|int, string>> $options valor => etiqueta, o grup => [valor => etiqueta]
 * @var string|int|null $value
 * @var string|null $help
 * @var string|null $empty Text de l'opció buida (si n'hi ha)
 * @var bool $required
 */
$id = 'camp-' . $name;
$error = field_error($name);
$current = (string) ($value ?? old($name));
$describedBy = trim(($help ?? null ? $id . '-ajuda ' : '') . ($error ? $id . '-error' : ''));
?>
<div>
  <label class="field-label" for="<?= e($id) ?>"><?= e($label) ?></label>
  <select class="field-select" id="<?= e($id) ?>" name="<?= e($name) ?>"
    <?php if (!empty($required)): ?>required<?php endif; ?>
    <?php if ($error): ?>aria-invalid="true"<?php endif; ?>
    <?php if ($describedBy !== ''): ?>aria-describedby="<?= e($describedBy) ?>"<?php endif; ?>>
    <?php if (isset($empty)): ?><option value=""><?= e($empty) ?></option><?php endif; ?>
    <?php foreach ($options as $optValue => $optLabel): ?>
      <?php if (is_array($optLabel)): ?>
        <optgroup label="<?= e($optValue) ?>">
          <?php foreach ($optLabel as $subValue => $subLabel): ?>
            <option value="<?= e($subValue) ?>"<?= (string) $subValue === $current ? ' selected' : '' ?>><?= e($subLabel) ?></option>
          <?php endforeach; ?>
        </optgroup>
      <?php else: ?>
        <option value="<?= e($optValue) ?>"<?= (string) $optValue === $current ? ' selected' : '' ?>><?= e($optLabel) ?></option>
      <?php endif; ?>
    <?php endforeach; ?>
  </select>
  <?php if (!empty($help)): ?><p class="field-help" id="<?= e($id) ?>-ajuda"><?= e($help) ?></p><?php endif; ?>
  <?php if ($error): ?><p class="field-error" id="<?= e($id) ?>-error"><?= e($error) ?></p><?php endif; ?>
</div>
