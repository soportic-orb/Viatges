<?php
/**
 * Extres triats d'un vol (0.19.0): seients, maletes i altres serveis, amb el passatger, el tram i el preu.
 *
 * @var list<array<string, mixed>> $lines
 */
?>
<ul class="grid gap-2 text-sm">
  <?php foreach ($lines as $l): ?>
    <li class="flex flex-wrap items-start justify-between gap-x-3">
      <span class="flex min-w-0 items-start gap-2"><?= icon(($l['category'] ?? '') === 'seat' ? 'armchair' : (($l['category'] ?? '') === 'baggage' ? 'luggage' : 'check'), 'mt-0.5 size-4 shrink-0 text-accent-ink') ?>
        <span><span class="font-semibold"><?= e((string) $l['label']) ?></span> · <?= e((string) $l['passenger']) ?> <span class="text-ink-soft">(<?= e((string) $l['segment']) ?>)</span></span></span>
      <span class="font-semibold"><?= e((int) $l['price_cents'] > 0 ? format_eur((int) $l['price_cents'], true) : t('Inclòs')) ?></span>
    </li>
  <?php endforeach; ?>
</ul>
