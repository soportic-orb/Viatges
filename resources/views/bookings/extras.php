<?php
/**
 * Extres del vol abans de pagar (0.19.0): seient amb el plànol de l'avió, maletes i altres serveis de la
 * companyia, per tram i passatger. Tot és opcional.
 *
 * @var \App\Core\View $view
 * @var array<string, mixed> $b
 * @var array<string, mixed> $details
 * @var list<array<string, mixed>> $segments FlightExtras::segments()
 * @var array<string, mixed> $choice Selecció actual (seat, bag, other)
 * @var int $baseCents Preu del vol sense extres
 */
use App\Services\Booking\FlightExtras;

$view->extends('layouts.app', ['title' => t('Seients, maletes i extres')]);
$seatTypes = ['extra_legroom' => t('Més espai per a les cames'), 'exit' => t('Sortida d\'emergència'), 'standard' => t('Estàndard')];
$positions = ['window' => t('finestra'), 'aisle' => t('passadís'), 'middle' => t('al mig')];
$money = static fn (int $cents): string => $cents > 0 ? format_eur($cents, true) : t('Inclòs');
$included = (array) ($details['baggage'] ?? []);
?>
<a href="/reserves/<?= (int) $b['id'] ?>" class="inline-flex min-h-11 items-center text-sm">&larr; <?= e(t('Torna a la reserva')) ?></a>
<p class="kicker mt-2"><?= e(t('Vol')) ?> · <?= e((string) $b['title']) ?></p>
<h1 class="mt-2 text-4xl"><?= e(t('Seients, maletes i extres')) ?></h1>
<p class="mt-2 max-w-2xl text-ink-soft"><?= e(t('Opcional. Trieu el seient de cada passatger, afegiu maletes o altres serveis de la companyia. Els extres se sumen al preu del vol (:amount) i el total es mostra abans de pagar.', ['amount' => format_eur($baseCents, true)])) ?></p>

<?php if ($included !== []): ?>
  <section class="panel mt-6 max-w-3xl" aria-labelledby="equipatge-inclos">
    <h2 id="equipatge-inclos" class="text-base font-semibold"><?= e(t('Inclòs a la tarifa')) ?></h2>
    <ul class="mt-2 flex flex-wrap gap-2">
      <?php foreach ($included as $bag): ?><li class="tag"><?= icon('luggage', 'size-4') ?><?= e(FlightExtras::bagLabel($bag)) ?></li><?php endforeach; ?>
    </ul>
  </section>
<?php endif; ?>

<form method="post" action="/reserves/<?= (int) $b['id'] ?>/extres" class="mt-6 grid max-w-3xl gap-8" x-data="busySubmit" @submit="submit">
  <?= csrf_field() ?>
  <?php foreach ($segments as $seg): $i = $seg['index']; ?>
    <section aria-labelledby="tram-<?= $i ?>" class="grid gap-4">
      <h2 id="tram-<?= $i ?>" class="section-title flex items-center gap-2"><?= icon('plane', 'size-5 text-accent-ink') ?><?= e($seg['label']) ?></h2>
      <?php foreach ($seg['passengers'] as $pax): $p = $pax['index']; $map = $pax['seat_map'];
          $chosen = $choice['seat'][$i][$p] ?? null; $chosenSeat = $chosen !== null ? ($map['services'][(int) $chosen] ?? null) : null; ?>
        <fieldset class="panel grid gap-4">
          <legend class="sr-only"><?= e(t(':name, :segment', ['name' => $pax['name'], 'segment' => $seg['label']])) ?></legend>
          <p class="font-semibold" aria-hidden="true"><?= e($pax['name']) ?> <span class="font-normal text-ink-soft">· <?= e(['adult' => t('Adult'), 'child' => t('Infant'), 'infant' => t('Nadó')][$pax['type']] ?? '') ?></span></p>

          <?php if ($map !== null): ?>
            <details class="seat-picker"<?= field_error("seat.{$i}.{$p}") ? ' open' : '' ?>>
              <summary class="seat-picker-summary">
                <?= icon('armchair', 'size-5 text-accent-ink') ?>
                <span class="min-w-0 flex-1"><?= e(t('Seient')) ?>:
                  <strong><?= e($chosenSeat !== null ? $chosenSeat['seat']['number'] . ' · ' . $money((int) $chosenSeat['price_cents']) : t('sense triar (l\'assigna la companyia)')) ?></strong></span>
                <span class="text-sm font-semibold text-accent-ink"><?= e(t('Plànol de l\'avió')) ?></span>
              </summary>
              <?php if ($msg = field_error("seat.{$i}.{$p}")): ?><p class="field-error mt-2" role="alert"><?= e($msg) ?></p><?php endif; ?>
              <div class="mt-3 grid gap-3">
                <label class="flex min-h-11 cursor-pointer items-center gap-3">
                  <input type="radio" name="seat[<?= $i ?>][<?= $p ?>]" value="" class="size-5"<?= $chosen === null ? ' checked' : '' ?>>
                  <span><?= e(t('Sense seient triat: la companyia l\'assigna en fer la facturació')) ?></span>
                </label>
                <div class="seat-map" role="group" aria-label="<?= e(t('Plànol de seients de :segment per a :name', ['segment' => $seg['label'], 'name' => $pax['name']])) ?>">
                  <div class="seat-row seat-row--head" aria-hidden="true">
                    <?php foreach ($map['columns'] as $col): ?><span class="seat-cell"><?= e((string) ($col ?? '')) ?></span><?php endforeach; ?>
                  </div>
                  <?php foreach ($map['rows'] as $row => $cols): ?>
                    <div class="seat-row">
                      <?php foreach ($map['columns'] as $col): ?>
                        <?php if ($col === null): ?>
                          <span class="seat-cell seat-aisle" aria-hidden="true"><?= (int) $row ?></span>
                        <?php elseif (!isset($cols[$col])): ?>
                          <span class="seat-cell" aria-hidden="true"></span>
                        <?php else: $n = $cols[$col]; $s = $map['services'][$n]; $free = !empty($s['seat']['available']); $type = $s['seat']['type']; ?>
                          <label class="seat-cell seat seat--<?= e(isset($seatTypes[$type]) ? $type : 'standard') ?>" title="<?= e($s['seat']['number'] . ($free ? ' · ' . $money((int) $s['price_cents']) : '')) ?>">
                            <input type="radio" name="seat[<?= $i ?>][<?= $p ?>]" value="<?= (int) $n ?>" class="seat-input"<?= $free ? '' : ' disabled' ?><?= $chosen !== null && (int) $chosen === (int) $n ? ' checked' : '' ?>>
                            <span class="seat-face" aria-hidden="true"><?= $free ? e((string) $s['seat']['column']) : icon('x', 'size-4') ?></span>
                            <span class="sr-only"><?= e(t('Seient :n', ['n' => $s['seat']['number']])) ?>, <?= e(implode(', ', array_filter([$positions[$s['seat']['position']] ?? null, $type !== 'standard' ? ($seatTypes[$type] ?? null) : null]))) ?>, <?= e($free ? $money((int) $s['price_cents']) : t('ocupat')) ?></span>
                          </label>
                        <?php endif; ?>
                      <?php endforeach; ?>
                    </div>
                  <?php endforeach; ?>
                </div>
                <?php
                // Llegenda: preu de cada tipus de seient lliure (de... a...).
                $range = [];
                foreach ($map['services'] as $s) {
                    if (!empty($s['seat']['available'])) {
                        $t = isset($seatTypes[$s['seat']['type']]) ? $s['seat']['type'] : 'standard';
                        $range[$t] = [min($range[$t][0] ?? PHP_INT_MAX, (int) $s['price_cents']), max($range[$t][1] ?? 0, (int) $s['price_cents'])];
                    }
                }
                ?>
                <ul class="seat-legend">
                  <?php foreach ($seatTypes as $t => $label): if (!isset($range[$t])) { continue; } [$lo, $hi] = $range[$t]; ?>
                    <li><span class="seat-swatch seat--<?= e($t) ?>" aria-hidden="true"></span><?= e($label) ?>: <?= e($lo === $hi ? $money($lo) : t('de :from a :to', ['from' => $money($lo), 'to' => $money($hi)])) ?></li>
                  <?php endforeach; ?>
                  <li><span class="seat-swatch seat--taken" aria-hidden="true"></span><?= e(t('Ocupat')) ?></li>
                </ul>
              </div>
            </details>
          <?php elseif ($pax['type'] === 'infant'): ?>
            <p class="text-sm text-ink-soft"><?= e(t('Els nadons viatgen a la falda d\'un adult i no tenen seient propi.')) ?></p>
          <?php endif; ?>

          <?php if ($pax['bags'] !== []): ?>
            <div class="grid gap-3">
              <p class="flex items-center gap-2 font-semibold"><?= icon('luggage', 'size-5 text-accent-ink') ?><?= e(t('Maletes')) ?></p>
              <?php if ($msg = field_error("bag.{$i}.{$p}")): ?><p class="field-error" role="alert"><?= e($msg) ?></p><?php endif; ?>
              <?php foreach ($pax['bags'] as $n => $s): $fid = "bag-{$i}-{$p}-{$n}"; $qty = (int) ($choice['bag'][$i][$p][$n] ?? 0); ?>
                <div class="flex flex-wrap items-center justify-between gap-3">
                  <label for="<?= e($fid) ?>" class="min-w-0"><?= e(FlightExtras::bagLabel($s['bag'])) ?>
                    <span class="block text-sm text-ink-soft"><?= e($s['price_cents'] > 0 ? t(':price cadascuna', ['price' => format_eur((int) $s['price_cents'], true)]) : t('Inclòs')) ?></span></label>
                  <select id="<?= e($fid) ?>" name="bag[<?= $i ?>][<?= $p ?>][<?= (int) $n ?>]" class="field-input w-24">
                    <?php for ($q = 0; $q <= (int) $s['bag']['max']; $q++): ?><option value="<?= $q ?>"<?= $q === $qty ? ' selected' : '' ?>><?= $q ?></option><?php endfor; ?>
                  </select>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <?php if ($pax['other'] !== []): ?>
            <div class="grid gap-2">
              <p class="font-semibold"><?= e(t('Altres serveis')) ?></p>
              <?php if ($msg = field_error("other.{$i}.{$p}")): ?><p class="field-error" role="alert"><?= e($msg) ?></p><?php endif; ?>
              <?php foreach ($pax['other'] as $n => $s): $on = in_array((int) $n, array_map('intval', (array) ($choice['other'][$i][$p] ?? [])), true); ?>
                <label class="flex min-h-11 cursor-pointer items-center justify-between gap-3">
                  <span class="flex items-center gap-3"><input type="checkbox" name="other[<?= $i ?>][<?= $p ?>][]" value="<?= (int) $n ?>" class="size-5"<?= $on ? ' checked' : '' ?>><?= e((string) $s['label']) ?></span>
                  <span class="text-sm font-semibold"><?= e($money((int) $s['price_cents'])) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </fieldset>
      <?php endforeach; ?>
    </section>
  <?php endforeach; ?>

  <div class="flex flex-wrap gap-3">
    <button type="submit" class="btn-primary" :disabled="busy" :aria-busy="busy"><?= icon('credit-card', 'size-4') ?><span x-show="idle"><?= e(t('Desa i continua al pagament')) ?></span><span x-show="busy" x-cloak><?= e(t('Afegint els extres…')) ?></span></button>
    <a href="/reserves/<?= (int) $b['id'] ?>/pagament" class="btn-ghost"><?= e(($details['extras']['lines'] ?? []) === [] ? t('Continua sense extres') : t('Continua sense canvis')) ?></a>
  </div>
</form>
