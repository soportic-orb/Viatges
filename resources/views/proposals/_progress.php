<?php
/**
 * Barra de progrés que consulta l'estat al servidor (Alpine pollStatus).
 *
 * @var string $url
 * @var array{progress: int, label: string} $status
 * @var string $heading
 */
?>
<div class="panel mt-6" x-data="pollStatus" data-url="<?= e($url) ?>" data-progress="<?= e($status['progress']) ?>" data-label="<?= e($status['label']) ?>">
  <h2 class="text-xl"><?= e($heading) ?></h2>
  <progress class="progress-bar mt-4" max="100" value="<?= e($status['progress']) ?>" x-bind:value="progress" aria-label="<?= e(t('Progrés')) ?>"></progress>
  <p class="mt-3 text-sm text-ink-soft" role="status" aria-live="polite" x-text="label"><?= e($status['label']) ?></p>
  <p class="mt-2 text-sm text-ink-soft"><?= e(t('Podeu tancar aquesta pàgina: la feina continua al servidor.')) ?> <a href=""><?= e(t('Actualitza')) ?></a></p>
</div>
