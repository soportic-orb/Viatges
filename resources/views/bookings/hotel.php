<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed> $p */
/** @var string $hotelId */
/** @var array<string, mixed> $hotel */
/** @var list<array<string, mixed>> $offers Amb `room_info` (habitació de la fitxa) quan es troba */
/** @var array<string, mixed> $info Fitxa de l'hotel (0.19.0); buida si no s'ha pogut llegir */
/** @var array<string, mixed> $guests */
/** @var array<string, string> $holder */
/** @var string $paymentMode */
$view->extends('layouts.app', ['title' => t('Reserva: :name', ['name' => (string) $hotel['name']])]);
$hasMap = ($info['lat'] ?? null) !== null && ($info['lon'] ?? null) !== null;
if ($hasMap) {
    $view->start('head');
    echo $view->partial('partials.map-assets');
    $view->end();
}
$nights = max(1, (int) (new DateTimeImmutable((string) $p['starts_on']))->diff(new DateTimeImmutable((string) $p['ends_on']))->days);
$chosen = (string) old('offer_id', $offers[0]['offer_id'] ?? '');
// Només es mostren fotos https dels servidors permesos (provider_image), que són els mateixos de la CSP.
$photos = array_values(array_filter(array_map(static function (array $img): ?array {
    $url = provider_image($img['url'] ?? null);
    return $url !== null ? ['url' => $url, 'thumb' => provider_image($img['thumb'] ?? null) ?? $url, 'caption' => (string) ($img['caption'] ?? '')] : null;
}, (array) ($info['images'] ?? []))));
$facilities = array_values((array) ($info['facilities'] ?? []));
$description = (string) ($info['description'] ?? '');
$img = static fn (array $ph, string $alt, string $class, bool $eager = false): string => '<img src="' . e($ph['thumb']) . '" alt="' . e($ph['caption'] !== '' ? $ph['caption'] : $alt)
    . '" class="' . e($class) . '" loading="' . ($eager ? 'eager' : 'lazy') . '" decoding="async" referrerpolicy="no-referrer">';
?>
<a href="/propostes/<?= (int) $p['id'] ?>#on-dormir" class="inline-flex min-h-11 items-center text-sm">&larr; <?= e(t('Torna a la proposta')) ?></a>
<p class="kicker mt-2"><?= e((string) $p['destination_name']) ?> · <?= e(format_date((string) $p['starts_on'], false)) ?> – <?= e(format_date((string) $p['ends_on'], false)) ?> · <?= e(tn(':n nit', ':n nits', $nights)) ?></p>
<h1 class="mt-2 text-4xl"><?= e((string) $hotel['name']) ?></h1>
<ul class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-ink-soft">
  <?php if (!empty($info['stars'])): ?><li class="flex items-center gap-1"><?= icon('star-filled', 'size-4 text-accent-ink') ?><?= e(tn(':n estrella', ':n estrelles', (int) $info['stars'])) ?></li><?php endif; ?>
  <?php if (!empty($info['rating'])): ?><li class="flex items-center gap-1"><?= icon('star', 'size-4') ?><?= e(number_format((float) $info['rating'], 1, ',', '')) ?>/5<?= !empty($info['reviews']) ? ' · ' . e(tn(':n opinió', ':n opinions', (int) $info['reviews'])) : '' ?></li><?php endif; ?>
  <?php if (!empty($hotel['address'])): ?><li class="flex items-center gap-1"><?= icon('map-pin', 'size-4') ?><?= e((string) $hotel['address']) ?></li><?php endif; ?>
</ul>

<?php if ($photos !== []): ?>
  <section class="mt-6" aria-label="<?= e(t('Fotos de l\'hotel')) ?>">
    <div class="hotel-gallery">
      <?php foreach (array_slice($photos, 0, 5) as $i => $ph): ?>
        <a href="<?= e($ph['url']) ?>" target="_blank" rel="noopener noreferrer" class="<?= $i === 0 ? 'hotel-gallery-main' : 'hotel-gallery-item' ?>">
          <?= $img($ph, (string) $hotel['name'], 'size-full object-cover', $i === 0) ?><span class="sr-only"> <?= e(t('(s\'obre en una pestanya nova)')) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
    <?php if (count($photos) > 5): ?>
      <details class="mt-3">
        <summary class="btn-ghost cursor-pointer list-none text-sm"><?= icon('photo', 'size-4') ?><?= e(t('Mostra totes les fotos (:n)', ['n' => count($photos)])) ?></summary>
        <ul class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
          <?php foreach (array_slice($photos, 5) as $ph): ?>
            <li><a href="<?= e($ph['url']) ?>" target="_blank" rel="noopener noreferrer" class="block aspect-[4/3] overflow-hidden rounded-xl"><?= $img($ph, (string) $hotel['name'], 'size-full object-cover') ?><span class="sr-only"> <?= e(t('(s\'obre en una pestanya nova)')) ?></span></a></li>
          <?php endforeach; ?>
        </ul>
      </details>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($info !== []): ?>
<div class="mt-8 grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
  <div class="grid content-start gap-6">
    <?php if ($description !== ''): ?>
      <section aria-labelledby="sobre-hotel">
        <h2 id="sobre-hotel" class="section-title"><?= e(t('L\'hotel')) ?></h2>
        <?php if (mb_strlen($description) > 420): ?>
          <details class="read-more mt-2">
            <summary class="cursor-pointer list-none"><span class="read-more-text"><?= e(mb_substr($description, 0, 400)) ?>…</span> <span class="read-more-closed font-semibold text-accent-ink"><?= e(t('Llegeix-ne més')) ?></span><span class="read-more-open font-semibold text-accent-ink"><?= e(t('Mostra\'n menys')) ?></span></summary>
            <p class="text-ink-soft"><?= e($description) ?></p>
          </details>
        <?php else: ?>
          <p class="mt-2 text-ink-soft"><?= e($description) ?></p>
        <?php endif; ?>
      </section>
    <?php endif; ?>
    <?php if ($facilities !== []): ?>
      <section aria-labelledby="serveis-hotel">
        <h2 id="serveis-hotel" class="section-title"><?= e(t('Serveis de l\'hotel')) ?></h2>
        <ul class="mt-3 flex flex-wrap gap-2">
          <?php foreach (array_slice($facilities, 0, 12) as $f): ?><li class="tag"><?= icon('check', 'size-4') ?><?= e((string) $f) ?></li><?php endforeach; ?>
        </ul>
        <?php if (count($facilities) > 12): ?>
          <details class="mt-2">
            <summary class="btn-ghost cursor-pointer list-none text-sm"><?= icon('plus', 'size-4') ?><?= e(t('Mostra\'n :n més', ['n' => count($facilities) - 12])) ?></summary>
            <ul class="mt-3 flex flex-wrap gap-2">
              <?php foreach (array_slice($facilities, 12) as $f): ?><li class="tag"><?= icon('check', 'size-4') ?><?= e((string) $f) ?></li><?php endforeach; ?>
            </ul>
          </details>
        <?php endif; ?>
      </section>
    <?php endif; ?>
    <?php if ($hasMap): ?>
      <section aria-labelledby="ubicacio-hotel">
        <h2 id="ubicacio-hotel" class="section-title"><?= e(t('Ubicació')) ?></h2>
        <div class="mt-3">
          <?= $view->partial('components.map', ['id' => 'mapa-hotel', 'label' => t('Mapa amb la ubicació de :name', ['name' => (string) $hotel['name']]), 'class' => 'map-sm',
              'data' => ['points' => [['type' => 'hotel', 'lat' => (float) $info['lat'], 'lon' => (float) $info['lon'], 'title' => (string) $hotel['name'],
                  'lines' => array_values(array_filter([(string) ($hotel['address'] ?? '')])), 'links' => []]]]]) ?>
        </div>
      </section>
    <?php endif; ?>
  </div>
  <aside class="grid content-start gap-4">
    <?php if (!empty($info['checkin']) || !empty($info['checkout'])): ?>
      <div class="panel">
        <h2 class="text-base font-semibold"><?= e(t('Entrada i sortida')) ?></h2>
        <dl class="mt-2 grid grid-cols-2 gap-3 text-sm">
          <?php if (!empty($info['checkin'])): ?><div><dt class="text-ink-soft"><?= e(t('Entrada a partir de')) ?></dt><dd class="font-semibold"><?= e((string) $info['checkin']) ?></dd></div><?php endif; ?>
          <?php if (!empty($info['checkout'])): ?><div><dt class="text-ink-soft"><?= e(t('Sortida fins a')) ?></dt><dd class="font-semibold"><?= e((string) $info['checkout']) ?></dd></div><?php endif; ?>
        </dl>
      </div>
    <?php endif; ?>
    <?php if (!empty($info['important'])): ?>
      <div class="panel">
        <h2 class="text-base font-semibold"><?= e(t('Informació important')) ?></h2>
        <p class="mt-2 text-sm text-ink-soft"><?= e((string) $info['important']) ?></p>
      </div>
    <?php endif; ?>
  </aside>
</div>
<?php endif; ?>

<p class="mt-8 text-sm text-ink-soft"><?= e(tn(':n adult', ':n adults', (int) $guests['adults'])) ?><?= $guests['ages'] !== [] ? ' · ' . e(tn(':n infant', ':n infants', count($guests['ages']))) . ' (' . e(implode(', ', $guests['ages'])) . ')' : '' ?></p>

<?php if ($offers === []): ?>
  <div class="panel mt-4" role="status">
    <p><?= e(t('Aquest hotel no té habitacions lliures per a aquestes dates.')) ?></p>
    <a href="/propostes/<?= (int) $p['id'] ?>/hotels" class="btn-primary mt-4"><?= icon('search', 'size-4') ?><?= e(t('Mira altres hotels')) ?></a>
  </div>
<?php else: ?>
<form method="post" action="/propostes/<?= (int) $p['id'] ?>/hotels/<?= e(rawurlencode($hotelId)) ?>" class="mt-4 grid max-w-3xl gap-6" novalidate x-data="busySubmit" @submit="submit">
  <?= csrf_field() ?>
  <fieldset class="grid gap-3">
    <legend class="section-title"><?= e(t('Tria l\'habitació')) ?></legend>
    <p class="text-sm text-ink-soft"><?= e(t('Preus d\'ara per a tota l\'estada, amb impostos. El preu final es confirma abans de pagar.')) ?></p>
    <?php foreach ($offers as $i => $o): $oid = 'habitacio-' . $i; $room = $o['room_info'] ?? null;
        $roomPhoto = null;
        foreach ((array) ($room['photos'] ?? []) as $ph) {
            if (($u = provider_image($ph['thumb'] ?? $ph['url'] ?? null)) !== null) { $roomPhoto = ['url' => $u, 'thumb' => $u, 'caption' => (string) ($ph['caption'] ?? '')]; break; }
        }
        $amenities = array_values((array) ($room['amenities'] ?? [])); ?>
      <div class="panel grid gap-3 has-[:checked]:border-accent-btn">
        <label for="<?= e($oid) ?>" class="flex cursor-pointer flex-wrap items-start justify-between gap-3">
          <span class="flex min-w-0 items-start gap-3">
            <input type="radio" id="<?= e($oid) ?>" name="offer_id" value="<?= e((string) $o['offer_id']) ?>" class="mt-1 size-5 shrink-0"<?= $o['offer_id'] === $chosen ? ' checked' : '' ?>>
            <?php if ($roomPhoto !== null): ?><?= $img($roomPhoto, (string) $o['room'], 'room-photo') ?><?php endif; ?>
            <span class="min-w-0">
              <span class="block font-semibold"><?= e((string) $o['room']) ?></span>
              <span class="block text-sm text-ink-soft"><?= e((string) $o['board']) ?></span>
              <?php $facts = array_filter([
                  !empty($room['size_m2']) ? t(':n m²', ['n' => (int) $room['size_m2']]) : null,
                  !empty($room['max_occupancy']) ? tn('fins a :n persona', 'fins a :n persones', (int) $room['max_occupancy']) : null,
                  !empty($room['beds']) ? implode(', ', (array) $room['beds']) : null,
              ]); ?>
              <?php if ($facts !== []): ?><span class="block text-sm text-ink-soft"><?= e(implode(' · ', $facts)) ?></span><?php endif; ?>
              <span class="mt-1 block text-sm"><?= $o['refundable']
                  ? e(!empty($o['free_cancel_until']) ? t('Cancel·lació gratuïta fins al :date', ['date' => format_datetime((string) $o['free_cancel_until'])]) : t('Cancel·lació gratuïta'))
                  : e(t('No reemborsable')) ?></span>
            </span>
          </span>
          <span class="font-display text-2xl font-semibold"><?= e(format_eur((int) $o['total_cents'], true)) ?></span>
        </label>
        <?php if ($amenities !== [] || !empty($room['description'])): ?>
          <details class="room-details">
            <summary class="cursor-pointer text-sm font-semibold text-accent-ink"><?= e($amenities !== [] ? tn('Què inclou l\'habitació (:n servei)', 'Què inclou l\'habitació (:n serveis)', count($amenities)) : t('Més informació de l\'habitació')) ?></summary>
            <?php if (!empty($room['description'])): ?><p class="mt-2 text-sm text-ink-soft"><?= e((string) $room['description']) ?></p><?php endif; ?>
            <?php if ($amenities !== []): ?>
              <ul class="mt-2 grid gap-1 text-sm sm:grid-cols-2">
                <?php foreach ($amenities as $a): ?><li class="flex items-start gap-2"><?= icon('check', 'mt-0.5 size-4 shrink-0 text-accent-ink') ?><?= e((string) $a) ?></li><?php endforeach; ?>
              </ul>
            <?php endif; ?>
          </details>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </fieldset>
  <?= $view->partial('bookings._holder', ['prefix' => 'holder', 'holder' => $holder]) ?>
  <?= $view->partial('bookings._pay-note', ['paymentMode' => $paymentMode]) ?>
  <div class="flex flex-wrap gap-3">
    <button type="submit" class="btn-primary" :disabled="busy" :aria-busy="busy"><?= icon('credit-card', 'size-4') ?><span x-show="idle"><?= e(t('Continua al pagament')) ?></span><span x-show="busy" x-cloak><?= e(t('Preparant la reserva…')) ?></span></button>
    <a href="/propostes/<?= (int) $p['id'] ?>/hotels" class="btn-ghost"><?= e(t('Mira altres hotels')) ?></a>
  </div>
</form>
<?php endif; ?>
