<?php
/**
 * Etiqueta de l'estat d'una reserva.
 *
 * @var string $status
 */
$labels = [
    'pending_payment' => [t('Pendent de pagament'), 'bg-surface-alt text-ink'],
    'processing' => [t('En procés'), 'bg-surface-alt text-ink'],
    'confirmed' => [t('Confirmada'), 'bg-accent-btn text-white'],
    'cancelled' => [t('Cancel·lada'), 'bg-surface-alt text-ink-soft'],
    'cancelled_with_charges' => [t('Cancel·lada amb despeses'), 'bg-surface-alt text-ink-soft'],
    'failed' => [t('No s\'ha pogut fer'), 'bg-surface-alt text-danger'],
    'abandoned' => [t('Anul·lada'), 'bg-surface-alt text-ink-soft'],
];
[$label, $class] = $labels[$status] ?? [$status, 'bg-surface-alt text-ink'];
?>
<span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold <?= e($class) ?>"><?= e($label) ?></span>
