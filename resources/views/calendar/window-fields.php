<?php
/**
 * Camps comuns del formulari d'una finestra de disponibilitat.
 *
 * @var \App\Core\View $view
 * @var array<string, mixed>|null $window
 * @var array<string, string> $kinds
 * @var array<string, string> $tripTypes
 * @var array<string, string> $modes
 */
$window ??= null;
?>
<div class="grid gap-4 sm:grid-cols-2">
  <?= $view->partial('components.field', ['name' => 'starts_on', 'label' => t('Primer dia'), 'type' => 'date', 'required' => true, 'value' => old('starts_on', (string) ($window['starts_on'] ?? ''))]) ?>
  <?= $view->partial('components.field', ['name' => 'ends_on', 'label' => t('Últim dia'), 'type' => 'date', 'required' => true, 'value' => old('ends_on', (string) ($window['ends_on'] ?? ''))]) ?>
  <?= $view->partial('components.select', ['name' => 'kind', 'label' => t('Tipus'), 'options' => $kinds, 'value' => old('kind', (string) ($window['kind'] ?? 'trip'))]) ?>
  <?= $view->partial('components.select', ['name' => 'trip_type', 'label' => t('Tipus de viatge (opcional)'), 'options' => $tripTypes, 'empty' => t('Segons les preferències'), 'value' => old('trip_type', (string) ($window['trip_type'] ?? ''))]) ?>
</div>
<?= $view->partial('components.checks', ['name' => 'transport_modes', 'legend' => t('Transports per a aquestes dates (opcional)'), 'options' => $modes, 'selected' => (array) old('transport_modes', json_list($window['transport_modes'] ?? null)), 'help' => t('Si no en marqueu cap, s\'apliquen els de les preferències.')]) ?>
<?= $view->partial('components.field', ['name' => 'note', 'label' => t('Nota (opcional)'), 'value' => old('note', (string) ($window['note'] ?? ''))]) ?>
