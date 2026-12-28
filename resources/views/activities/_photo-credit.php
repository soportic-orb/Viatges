<?php
/**
 * Atribució visible d'una foto de Wikimedia Commons: autor, llicència i enllaç a la pàgina del fitxer.
 *
 * @var array{url: string, page_url: ?string, author: ?string, license: ?string, license_url: ?string, title: ?string} $photo
 */
$author = trim((string) ($photo['author'] ?? ''));
$license = trim((string) ($photo['license'] ?? ''));
$page = (string) ($photo['page_url'] ?? '');
if (!\App\Core\Config::get('app.photo_credits', false)) {
    return; // crèdit amagat (APP_PHOTO_CREDITS)
}
?>
<figcaption>
<details class="photo-credit-wrap">
<summary><span class="photo-credit-icon"><?= icon('camera', 'size-4') ?></span><span class="sr-only"><?= e(t('Crèdit de la foto')) ?></span></summary>
<p class="photo-credit">
  <?php if ($page !== '' && str_starts_with($page, 'https://')): ?>
    <a href="<?= e($page) ?>" rel="noopener noreferrer" target="_blank"><?= e($author !== '' ? mb_substr($author, 0, 60) : t('Foto')) ?></a>
  <?php else: ?>
    <?= e($author !== '' ? mb_substr($author, 0, 60) : t('Foto')) ?>
  <?php endif; ?>
  <?= e('· ' . implode(' · ', array_filter([$license, 'Wikimedia Commons']))) ?>
</p>
</details>
</figcaption>
