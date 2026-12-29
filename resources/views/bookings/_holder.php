<?php
/**
 * Dades del titular de la reserva (o contacte del vol). Només s'envien a Nuitee.
 *
 * @var \App\Core\View $view
 * @var string $prefix holder|contact
 * @var array<string, string> $holder Valors per defecte
 */
$field = static function (string $f, string $label, string $type = 'text', ?string $autocomplete = null) use ($view, $prefix, $holder): string {
    return $view->partial('components.field', ['name' => "{$prefix}[{$f}]", 'label' => $label, 'type' => $type, 'required' => true,
        'autocomplete' => $autocomplete, 'value' => (string) old("{$prefix}.{$f}", $holder[$f] ?? '')]);
};
?>
<div class="panel"><fieldset class="grid gap-4">
  <legend class="section-title"><?= e($prefix === 'contact' ? t('Persona de contacte') : t('Titular de la reserva')) ?></legend>
  <p class="text-sm text-ink-soft"><?= e(t('Nom i cognoms tal com consten al document. Aquestes dades només s\'envien a Nuitee per fer la reserva.')) ?></p>
  <div class="grid gap-4 sm:grid-cols-2">
    <?= $field('first_name', t('Nom'), 'text', 'given-name') ?>
    <?= $field('last_name', t('Cognoms'), 'text', 'family-name') ?>
    <?= $field('email', t('Correu electrònic'), 'email', 'email') ?>
    <div class="grid grid-cols-[6rem_1fr] gap-3">
      <?= $field('phone_prefix', t('Prefix'), 'text', 'tel-country-code') ?>
      <?= $field('phone', t('Telèfon'), 'tel', 'tel-national') ?>
    </div>
  </div>
</fieldset></div>
