<?php
/**
 * Avís del servidor com a toast (0.19.3): a dalt i al centre de la pàgina, per sobre del contingut, i
 * s'amaga sol (public/assets/js/ui.js). Sense JavaScript es queda visible i es pot tancar igualment amb el botó.
 */
$status = \App\Core\Session::getFlash('status');
?>
<?php if (is_string($status) && $status !== ''): ?>
  <div class="toast-region" aria-live="polite">
    <div class="toast" role="status">
      <span class="mt-0.5 shrink-0 text-accent-ink"><?= icon('info-circle') ?></span>
      <p class="min-w-0 flex-1"><?= e($status) ?></p>
      <button type="button" class="toast-close" aria-label="<?= e(t('Tanca l\'avís')) ?>"><?= icon('x', 'size-4') ?></button>
    </div>
  </div>
<?php endif; ?>
