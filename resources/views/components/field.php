<?php
/**
 * Camp de formulari amb etiqueta, ajuda i error accessibles.
 *
 * @var string $name
 * @var string $label
 * @var string $type
 * @var string|null $value
 * @var string|null $help
 * @var string|null $autocomplete
 * @var bool $required
 */
$type ??= 'text';
$id = 'camp-' . $name;
$error = field_error($name);
$describedBy = trim(($help ?? null ? $id . '-ajuda ' : '') . ($error ? $id . '-error' : ''));
?>
<div>
  <label class="field-label" for="<?= e($id) ?>"><?= e($label) ?></label>
  <input class="field-input" id="<?= e($id) ?>" name="<?= e($name) ?>" type="<?= e($type) ?>"
    <?php if ($type !== 'password'): ?>value="<?= e($value ?? old($name)) ?>"<?php endif; ?>
    <?php if (!empty($autocomplete)): ?>autocomplete="<?= e($autocomplete) ?>"<?php endif; ?>
    <?php if (!empty($required)): ?>required<?php endif; ?>
    <?php if ($error): ?>aria-invalid="true"<?php endif; ?>
    <?php if ($describedBy !== ''): ?>aria-describedby="<?= e($describedBy) ?>"<?php endif; ?>>
  <?php if (!empty($help)): ?><p class="field-help" id="<?= e($id) ?>-ajuda"><?= e($help) ?></p><?php endif; ?>
  <?php if ($error): ?><p class="field-error" id="<?= e($id) ?>-error"><?= e($error) ?></p><?php endif; ?>
</div>
