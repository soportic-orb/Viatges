<?php $status = \App\Core\Session::getFlash('status'); ?>
<?php if (is_string($status) && $status !== ''): ?>
  <div class="mb-6 flex items-start gap-3 rounded-2xl border border-line bg-surface p-4" role="status">
    <span class="mt-0.5 text-accent-ink"><?= icon('info-circle') ?></span>
    <p><?= e($status) ?></p>
  </div>
<?php endif; ?>
