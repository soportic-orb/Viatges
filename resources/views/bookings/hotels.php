<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed> $p */
/** @var list<array<string, mixed>> $hotels */
/** @var bool $unavailable */
$view->extends('layouts.app', ['title' => t('Hotels per reservar')]);
?>
<a href="/propostes/<?= (int) $p['id'] ?>#on-dormir" class="inline-flex min-h-11 items-center text-sm">&larr; <?= e(t('Torna a la proposta')) ?></a>
<p class="kicker mt-2"><?= e((string) $p['destination_name']) ?> · <?= e(format_date((string) $p['starts_on'], false)) ?> – <?= e(format_date((string) $p['ends_on'], false)) ?></p>
<h1 class="mt-2 text-4xl"><?= e(t('Hotels per reservar')) ?></h1>
<?php if ($unavailable): ?>
  <div class="panel mt-6" role="status"><p><?= e(t('El servei de reserves no respon ara mateix. Torneu-ho a provar d\'aquí a una estona.')) ?></p></div>
<?php elseif ($hotels === []): ?>
  <div class="panel mt-6" role="status"><p><?= e(t('No hi ha hotels amb habitacions lliures per a aquestes dates.')) ?></p></div>
<?php else: ?>
  <ul class="mt-6 grid gap-4">
    <?php foreach ($hotels as $h): ?>
      <li class="panel flex flex-wrap items-start justify-between gap-3">
        <div class="flex min-w-0 items-start gap-3">
        <?php if (($thumb = provider_image($h['thumbnail'] ?? null)) !== null): ?>
          <img src="<?= e($thumb) ?>" alt="" class="size-20 shrink-0 rounded-xl object-cover sm:size-28" loading="lazy" decoding="async" referrerpolicy="no-referrer">
        <?php endif; ?>
        <div class="min-w-0">
          <h2 class="text-lg font-semibold"><?= e((string) $h['name']) ?></h2>
          <ul class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-ink-soft">
            <?php if (!empty($h['stars'])): ?><li><?= e(tn(':n estrella', ':n estrelles', (int) $h['stars'])) ?></li><?php endif; ?>
            <?php if (!empty($h['rating'])): ?><li class="flex items-center gap-1"><?= icon('star', 'size-4') ?><?= e(number_format((float) $h['rating'], 1, ',', '')) ?></li><?php endif; ?>
            <?php if (!empty($h['free_cancellation'])): ?><li class="flex items-center gap-1"><?= icon('check', 'size-4') ?><?= e(t('Cancel·lació gratuïta')) ?></li><?php endif; ?>
          </ul>
        </div>
        </div>
        <div class="text-right">
          <p class="text-sm text-ink-soft"><?= e(t('des de')) ?></p>
          <p class="font-display text-2xl font-semibold"><?= e(format_eur((int) $h['total_cents'])) ?></p>
          <a href="/propostes/<?= (int) $p['id'] ?>/hotels/<?= e(rawurlencode((string) $h['hotel_id'])) ?>" class="btn-primary mt-2 text-sm"><?= icon('bed', 'size-4') ?><?= e(t('Fotos, habitacions i reserva')) ?><span class="sr-only"> (<?= e((string) $h['name']) ?>)</span></a>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
