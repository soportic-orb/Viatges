<?php
/**
 * Fotografia d'una destinació amb crèdit, o bloc de reserva si no n'hi ha.
 *
 * @var array{url?: string, alt: string, author?: string, author_url?: string, license?: string, license_url?: string, source_url?: string, provider?: string}|null $photo
 * @var string $name  Nom de la destinació (per al bloc de reserva)
 * @var string $class Classes del contenidor (mida/ràtio)
 */
$class ??= 'aspect-[16/10]';
?>
<div class="photo <?= e($class) ?>">
  <?php if (!empty($photo['url'])): ?>
    <img src="<?= e($photo['url']) ?>" alt="<?= e($photo['alt']) ?>" loading="lazy" decoding="async">
    <?php if (!empty($photo['author'])): ?>
      <p class="photo-credit">
        Foto:
        <?php if (($photo['provider'] ?? '') === 'unsplash'): ?>
          <a href="<?= e($photo['author_url'] ?? '#') ?>" rel="noopener" target="_blank"><?= e($photo['author']) ?></a>
          / <a href="https://unsplash.com/?utm_source=viatges_soportic&amp;utm_medium=referral" rel="noopener" target="_blank">Unsplash</a>
        <?php else: ?>
          <a href="<?= e($photo['source_url'] ?? '#') ?>" rel="noopener" target="_blank"><?= e($photo['author']) ?></a>
          · <a href="<?= e($photo['license_url'] ?? '#') ?>" rel="noopener license" target="_blank"><?= e($photo['license'] ?? '') ?></a>
        <?php endif; ?>
      </p>
    <?php endif; ?>
  <?php else: ?>
    <div class="photo-fallback" role="img" aria-label="<?= e($name) ?>"><span><?= e($name) ?></span></div>
  <?php endif; ?>
</div>
