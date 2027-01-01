<?php
/**
 * Detall d'un vol de la proposta (0.19.1): trams d'anada i tornada amb horaris, durada i escales, equipatge
 * inclòs i condicions de la tarifa. Dades desades de la cerca (Nuitee); el preu final es confirma en reservar.
 *
 * @var \App\Core\View $view
 * @var array<string, mixed> $p
 * @var int $n Posició de l'oferta a la llista (des d'1)
 * @var array<string, mixed> $offer
 * @var array<string, mixed> $flights proposals.flights
 * @var bool $bookable
 * @var bool $canSearchFlights
 */
$legs = array_values((array) ($offer['legs'] ?? []));
$returnLegs = array_values((array) ($offer['return_legs'] ?? []));
$first = $legs[0] ?? [];
$last = $legs[count($legs) - 1] ?? [];
$route = trim((string) ($first['from'] ?? '') . ' → ' . (string) ($last['to'] ?? ''), ' →');
$view->extends('layouts.app', ['title' => t('Vol :route', ['route' => $route])]);
$self = '/propostes/' . (int) $p['id'];
$ts = static fn (string $dt): ?int => $dt !== '' && ($t = strtotime(str_replace('T', ' ', $dt))) !== false ? $t : null;
$hhmm = static fn (string $dt): string => strlen($dt) >= 16 ? substr($dt, 11, 5) : $dt;
$duration = static fn (int $min): string => $min >= 60 ? sprintf('%d h %02d min', intdiv($min, 60), $min % 60) : sprintf('%d min', $min);
$expired = !empty($offer['expires_at']) && strtotime((string) $offer['expires_at']) !== false && strtotime((string) $offer['expires_at']) < time();
$directions = array_filter([['label' => t('Anada'), 'legs' => $legs], ['label' => t('Tornada'), 'legs' => $returnLegs]], static fn (array $d): bool => $d['legs'] !== []);
?>
<a href="<?= e($self) ?>#vols" class="inline-flex min-h-11 items-center text-sm">&larr; <?= e(t('Torna a la proposta')) ?></a>
<p class="kicker mt-2"><?= e((string) $p['destination_name']) ?> · <?= e(format_date((string) $p['starts_on'], false)) ?> – <?= e(format_date((string) $p['ends_on'], false)) ?></p>
<h1 class="mt-2 text-4xl"><?= e(t('Vol :route', ['route' => $route])) ?></h1>

<div class="mt-6 grid max-w-3xl gap-6">
  <section class="panel" aria-labelledby="resum-vol">
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div class="flex min-w-0 items-start gap-3">
        <?= $view->partial('components.carriers', ['offer' => $offer, 'size' => 'size-12']) ?>
        <div class="min-w-0">
          <h2 id="resum-vol" class="kicker"><?= e((string) ($offer['airline'] ?? '')) ?><?= ($offer['category'] ?? '') === 'best' ? ' · ' . e(t('Millor opció')) : '' ?></h2>
          <p class="mt-1 text-sm text-ink-soft"><?= e((int) ($offer['stops'] ?? 0) === 0 ? t('Directe') : tn(':n escala', ':n escales', (int) $offer['stops'])) ?>
            <?php if (!empty($offer['duration_min'])): ?> · <?= e(t(':time el vol d\'anada', ['time' => $duration((int) $offer['duration_min'])])) ?><?php endif; ?></p>
        </div>
      </div>
      <div class="sm:text-right">
        <p class="font-display text-3xl font-semibold"><?= e(format_eur((int) ($offer['price_cents'] ?? 0), true)) ?></p>
        <p class="text-xs text-ink-soft"><?= e($returnLegs !== [] ? t('anada i tornada, tota la família') : t('tota la família')) ?></p>
      </div>
    </div>
    <?php if ($bookable): ?>
      <a href="<?= e($self) ?>/vols/<?= (int) $n ?>/reserva" class="btn-primary mt-4"><?= icon('plane', 'size-4') ?><?= e(t('Reserva aquest vol')) ?></a>
      <p class="mt-2 text-sm text-ink-soft"><?= e(t('En reservar podreu triar el seient i afegir maletes. El preu final es confirma abans de pagar.')) ?></p>
    <?php elseif ($expired): ?>
      <p class="mt-4 text-sm" role="status"><?= e(t('Aquest preu ja ha caducat. Torneu a buscar vols per veure el preu d\'ara.')) ?></p>
      <?php if (!empty($canSearchFlights)): ?>
      <form method="post" action="<?= e($self) ?>/vols" class="mt-3"><?= csrf_field() ?>
        <button type="submit" class="btn-primary"><?= icon('plane', 'size-4') ?><?= e(t('Busca vols de nou')) ?></button></form>
      <?php endif; ?>
    <?php endif; ?>
  </section>

  <?php foreach ($directions as $d): $dl = $d['legs']; $day = substr((string) ($dl[0]['departs_at'] ?? ''), 0, 10);
      $start = $ts((string) ($dl[0]['departs_at'] ?? '')); $end = $ts((string) ($dl[count($dl) - 1]['arrives_at'] ?? '')); ?>
    <section class="panel" aria-label="<?= e($d['label']) ?>">
      <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="section-title"><?= e($d['label']) ?></h2>
        <p class="text-sm text-ink-soft"><?= e(trim(($day !== '' ? format_date($day) : '') . ($start !== null && $end !== null && $end > $start ? ' · ' . t(':time en total', ['time' => $duration(intdiv($end - $start, 60))]) : ''), ' ·')) ?></p>
      </div>
      <ol class="flight-timeline mt-4">
        <?php foreach ($dl as $i => $l):
            $dep = (string) ($l['departs_at'] ?? ''); $arr = (string) ($l['arrives_at'] ?? '');
            $nextDay = substr($arr, 0, 10) !== '' && substr($arr, 0, 10) !== substr($dep, 0, 10); ?>
          <?php if ($i > 0): $prevArr = $ts((string) ($dl[$i - 1]['arrives_at'] ?? '')); $thisDep = $ts($dep); ?>
            <li class="flight-layover"><?= icon('clock', 'size-4') ?><?= e(t('Escala a :airport', ['airport' => (string) ($l['from'] ?? '')])) ?><?= $prevArr !== null && $thisDep !== null && $thisDep > $prevArr ? ' · ' . e($duration(intdiv($thisDep - $prevArr, 60))) : '' ?></li>
          <?php endif; ?>
          <li class="flight-leg">
            <div class="flight-stop"><span class="flight-time"><?= e($hhmm($dep)) ?></span><span class="font-semibold"><?= e((string) ($l['from'] ?? '')) ?></span></div>
            <p class="flight-meta">
              <?= e(implode(' · ', array_filter([
                  (string) ($l['airline'] ?? ''),
                  (string) ($l['flight_number'] ?? ''),
                  !empty($l['duration_min']) ? $duration((int) $l['duration_min']) : '',
              ]))) ?>
            </p>
            <div class="flight-stop"><span class="flight-time"><?= e($hhmm($arr)) ?><?php if ($nextDay): ?> <span class="text-xs text-ink-soft"><?= e(t('(+1 dia)')) ?></span><?php endif; ?></span><span class="font-semibold"><?= e((string) ($l['to'] ?? '')) ?></span></div>
          </li>
        <?php endforeach; ?>
      </ol>
    </section>
  <?php endforeach; ?>

  <section class="panel" aria-labelledby="condicions-vol">
    <h2 id="condicions-vol" class="section-title"><?= e(t('Tarifa i equipatge')) ?></h2>
    <?php if (!empty($offer['baggage'])): ?>
      <div class="mt-3"><p class="mb-2 text-sm text-ink-soft"><?= e(t('Inclòs a la tarifa')) ?></p><?= $view->partial('components.baggage', ['baggage' => (array) $offer['baggage']]) ?></div>
    <?php endif; ?>
    <dl class="mt-3 grid gap-3 sm:grid-cols-2">
      <?php if (!empty($offer['fare'])): ?><div><dt class="text-sm text-ink-soft"><?= e(t('Tarifa')) ?></dt><dd class="font-semibold"><?= e((string) $offer['fare']) ?></dd></div><?php endif; ?>
      <?php if (isset($offer['checked_bag']) && empty($offer['baggage'])): ?><div><dt class="text-sm text-ink-soft"><?= e(t('Maleta facturada')) ?></dt><dd class="font-semibold"><?= e($offer['checked_bag'] ? t('Inclosa') : t('No inclosa')) ?></dd></div><?php endif; ?>
      <?php if (isset($offer['refundable'])): ?><div><dt class="text-sm text-ink-soft"><?= e(t('Cancel·lació')) ?></dt><dd class="font-semibold"><?= e($offer['refundable'] ? t('Reemborsable') : t('No reemborsable')) ?></dd></div><?php endif; ?>
      <?php if (!empty($flights['consulted_at'])): ?><div><dt class="text-sm text-ink-soft"><?= e(t('Preu consultat')) ?></dt><dd class="font-semibold"><?= e(format_datetime((string) $flights['consulted_at'])) ?></dd></div><?php endif; ?>
    </dl>
    <p class="mt-4 text-sm text-ink-soft"><?= e(t('Horaris i preu de la companyia a través de Nuitee, del moment de la cerca. En reservar es tornen a comprovar.')) ?></p>
  </section>
</div>
