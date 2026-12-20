<?php
/**
 * Fotografia d'una destinació amb crèdit visible (PLAN §5 bis), o bloc de reserva si no n'hi ha.
 * Accepta una fila de destination_photos (es calcula l'URL: hotlink d'Unsplash o còpia local).
 *
 * @var array<string, mixed>|null $photo
 * @var string $name  Nom de la destinació (per al bloc de reserva)
 * @var string $class Classes del contenidor (mida/ràtio)
 * @var bool $fallbackLabel Si el bloc de reserva mostra el nom (no cal quan el títol ja hi va a sobre)
 */
$class ??= 'aspect-[16/10]';
$fallbackLabel ??= true;
$src = $photo !== null ? ($photo['display_url'] ?? \App\Services\Photos\PhotoService::displayUrl($photo)) : null;
$provider = (string) ($photo['provider'] ?? '');
$utm = 'utm_source=' . rawurlencode((string) \App\Core\Config::get('providers.unsplash.app_name', 'viatges_soportic')) . '&utm_medium=referral';
$sourceName = match ($provider) {
    'unsplash' => 'Unsplash',
    'openverse' => 'Openverse',
    'commons' => 'Wikimedia Commons',
    default => '',
};
?>
<div class="photo <?= e($class) ?>">
  <?php if (!empty($src)): ?>
    <img src="<?= e($src) ?>" alt="<?= e($photo['alt'] ?? $name) ?>" loading="lazy" decoding="async"
      <?php if (!empty($photo['width']) && !empty($photo['height'])): ?>width="<?= (int) $photo['width'] ?>" height="<?= (int) $photo['height'] ?>"<?php endif; ?>>
    <p class="photo-credit">
      <?= e(t('Foto:')) ?>
      <?php if ($provider === 'unsplash'): ?>
        <a href="<?= e($photo['author_url'] ?? ('https://unsplash.com/?' . $utm)) ?>" rel="noopener" target="_blank"><?= e($photo['author'] ?? t('Autor')) ?></a>
        / <a href="<?= e('https://unsplash.com/?' . $utm) ?>" rel="noopener" target="_blank">Unsplash</a>
      <?php else: ?>
        <?php if (!empty($photo['author'])): ?>
          <?php if (!empty($photo['author_url'])): ?>
            <a href="<?= e($photo['author_url']) ?>" rel="noopener" target="_blank"><?= e($photo['author']) ?></a>
          <?php else: ?><?= e($photo['author']) ?><?php endif; ?> /
        <?php endif; ?>
        <a href="<?= e($photo['source_url'] ?? '#') ?>" rel="noopener" target="_blank"><?= e($sourceName !== '' ? $sourceName : t('Font')) ?></a>
        <?php if (!empty($photo['license'])): ?>
          · <?php if (!empty($photo['license_url'])): ?><a href="<?= e($photo['license_url']) ?>" rel="noopener license" target="_blank"><?= e($photo['license']) ?></a><?php else: ?><?= e($photo['license']) ?><?php endif; ?>
        <?php endif; ?>
      <?php endif; ?>
    </p>
  <?php else: ?>
    <?php if ($fallbackLabel): ?>
      <div class="photo-fallback" role="img" aria-label="<?= e($name) ?>"><span><?= e($name) ?></span></div>
    <?php else: ?>
      <div class="photo-fallback" aria-hidden="true"></div>
    <?php endif; ?>
  <?php endif; ?>
</div>
