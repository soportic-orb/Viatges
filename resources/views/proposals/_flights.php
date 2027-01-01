<?php
/**
 * Vols de la proposta (0.17.0): llista de vols (Nuitee des de 0.18.0; abans Google Flights via SerpApi) desada a `proposals.flights`. A les propostes en
 * avió ve de la generació; a la resta, del botó «Busca vols», que només gasta quota quan la família el prem.
 *
 * @var array<string, mixed> $p
 * @var array<string, mixed>|null $flights
 * @var bool $canSearchFlights
 * @var string $self
 * @var bool $canBook
 */
$offers = array_values((array) ($flights['offers'] ?? []));
if ($offers === [] && !$canSearchFlights) {
    return;
}
$hhmm = static fn (string $dt): string => strlen($dt) >= 16 ? substr($dt, 11, 5) : $dt;
$duration = static fn (int $min): string => $min >= 60 ? sprintf('%d h %02d min', intdiv($min, 60), $min % 60) : sprintf('%d min', $min);
// Mentre el proveïdor respon (uns segons), el botó es desactiva i diu «Buscant vols…».
$searchForm = static function (string $label, string $class) use ($self): string {
    return '<form method="post" action="' . e($self) . '/vols" x-data="busySubmit" @submit="submit">' . csrf_field()
        . '<button type="submit" class="' . e($class) . '" :disabled="busy" :aria-busy="busy">' . icon('plane', 'size-4')
        . '<span x-show="idle">' . e($label) . '</span><span x-show="busy" x-cloak>' . e(t('Buscant vols…')) . '</span></button></form>';
};
$lastError = is_string($flights['last_error'] ?? null) ? (string) $flights['last_error'] : null;
$searchUrl = (string) ($flights['search_url'] ?? '');
?>
<section class="mt-10" id="vols" aria-labelledby="titol-vols">
  <h2 id="titol-vols" class="section-title"><?= e(t('Vols')) ?></h2>
  <?php if ($lastError !== null): ?>
    <div class="mt-3 flex items-start gap-3 rounded-2xl border border-line bg-surface p-4" role="status">
      <span class="mt-0.5 text-accent-ink"><?= icon('info-circle') ?></span>
      <div>
        <p><?= e(\App\Http\Controllers\Planner\ProposalsController::flightErrorMessage($lastError)) ?></p>
        <?php if (!empty($flights['last_attempt_at'])): ?><p class="text-sm text-ink-soft"><?= e(t('Última cerca: :date', ['date' => format_datetime((string) $flights['last_attempt_at'])])) ?></p><?php endif; ?>
        <?php if ($offers === [] && $searchUrl !== ''): ?>
          <a href="<?= e($searchUrl) ?>" rel="noopener noreferrer" target="_blank" class="btn-ghost mt-2 text-sm"><?= icon('external-link', 'size-4') ?><?= e(t('Mira-ho a Google Flights')) ?><span class="sr-only"> <?= e(t('(s\'obre en una pestanya nova)')) ?></span></a>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
  <?php if ($offers === []): ?>
    <div class="panel mt-3 flex flex-wrap items-center justify-between gap-4">
      <p class="text-ink-soft"><?= e(t('Voleu veure quins vols hi ha per a aquestes dates? Us els busquem ara, amb el preu per a tota la família.')) ?></p>
      <?= $searchForm($lastError !== null ? t('Torna a provar') : t('Busca vols'), 'btn-primary') ?>
    </div>
  <?php else: ?>
    <p class="mt-1 text-sm text-ink-soft">
      <?= e(t(':origins – :airport · preu d\'anada i tornada per a tota la família; horaris del vol d\'anada.', [
          'origins' => implode('/', (array) ($flights['origins'] ?? [])), 'airport' => (string) ($flights['airport'] ?? '')])) ?>
      <?php if (!empty($flights['consulted_at'])): ?> <?= e(t('Consultat el :date', ['date' => format_datetime((string) $flights['consulted_at'])])) ?>.<?php endif; ?>
      <?php if (!empty($flights['is_estimate'])): ?> <?= e(t('Última consulta coneguda.')) ?><?php endif; ?>
    </p>
    <?php
    // 0.19.3: si els preus de la llista ja han caducat, es diu ben clar i el botó per tornar a buscar passa a ser el principal.
    $expired = \App\Services\Travel\TravelData::offersExpired($offers, 0);
    ?>
    <?php if ($expired): ?>
      <div class="panel mt-3 flex flex-wrap items-center justify-between gap-4" role="status">
        <p class="flex items-start gap-2"><span class="mt-0.5 text-accent-ink"><?= icon('clock') ?></span><span><?= e(t('Els preus d\'aquests vols han caducat. Torneu a buscar per veure els vols i els preus d\'ara.')) ?></span></p>
        <?php if ($canSearchFlights): ?><?= $searchForm(t('Busca vols de nou'), 'btn-primary') ?><?php endif; ?>
      </div>
    <?php endif; ?>
    <?php
    // Reserva del vol amb Nuitee (0.18.0): només les ofertes amb identificador i encara no caducades.
    $canBook = !empty($canBook);
    $renderOffer = static function (array $o, int $n) use ($hhmm, $duration, $canBook, $self, $view): string {
        $bookable = \App\Http\Controllers\Planner\ProposalsController::flightBookable($o, $canBook);
        $legs = array_values((array) ($o['legs'] ?? []));
        $first = $legs[0] ?? []; $last = $legs[count($legs) - 1] ?? [];
        $stops = (int) ($o['stops'] ?? max(0, count($legs) - 1));
        $via = array_slice(array_column($legs, 'to'), 0, -1);
        ob_start(); ?>
        <li class="panel flight-card">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex min-w-0 items-start gap-3">
            <?= $view->partial('components.carriers', ['offer' => $o]) ?>
            <div class="min-w-0">
              <p class="kicker"><?= e((string) ($o['airline'] ?? '')) ?><?= ($o['category'] ?? '') === 'best' ? ' · ' . e(t('Millor opció')) : '' ?></p>
              <p class="mt-1 text-lg font-semibold"><a href="<?= e($self) ?>/vols/<?= $n + 1 ?>" class="flight-card-link"><?= e($hhmm((string) ($first['departs_at'] ?? ''))) ?> <?= e((string) ($first['from'] ?? '')) ?>
                <span aria-hidden="true">→</span><span class="sr-only"><?= e(t('fins a')) ?></span>
                <?= e($hhmm((string) ($last['arrives_at'] ?? ''))) ?> <?= e((string) ($last['to'] ?? '')) ?><span class="sr-only"> · <?= e(t('Detall del vol')) ?></span></a></p>
              <ul class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-ink-soft">
                <li class="flex items-center gap-1"><?= icon('clock', 'size-4') ?><?= e($duration((int) ($o['duration_min'] ?? 0))) ?></li>
                <li><?= e($stops === 0 ? t('Directe') : tn(':n escala', ':n escales', $stops)) ?><?= $via !== [] ? ' (' . e(implode(', ', $via)) . ')' : '' ?></li>
                <?php $numbers = array_filter(array_map(static fn (array $l): string => (string) ($l['flight_number'] ?? ''), $legs)); ?>
                <?php if ($numbers !== []): ?><li><?= e(implode(' · ', $numbers)) ?></li><?php endif; ?>
              </ul>
              <?php if (!empty($o['baggage'])): ?><div class="mt-2"><?= $view->partial('components.baggage', ['baggage' => (array) $o['baggage']]) ?></div><?php endif; ?>
            </div>
            </div>
            <div class="text-right">
              <p class="font-display text-2xl font-semibold"><?= e(format_eur((int) ($o['price_cents'] ?? 0))) ?></p>
              <?php if ($bookable): ?>
                <a href="<?= e($self) ?>/vols/<?= $n + 1 ?>/reserva" class="btn-primary mt-2 text-sm"><?= icon('plane', 'size-4') ?><?= e(t('Reserva')) ?><span class="sr-only"> (<?= e((string) ($o['airline'] ?? '')) ?>)</span></a>
              <?php endif; ?>
            </div>
          </div>
        </li>
        <?php return (string) ob_get_clean();
    };
    ?>
    <ul class="mt-3 grid gap-3">
      <?php foreach (array_slice($offers, 0, 3, true) as $n => $o): ?><?= $renderOffer($o, (int) $n) ?><?php endforeach; ?>
    </ul>
    <?php if (count($offers) > 3): ?>
      <details class="mt-3">
        <summary class="btn-ghost cursor-pointer list-none text-sm"><?= icon('plus', 'size-4') ?><?= e(t('Mostra\'n :n més', ['n' => count($offers) - 3])) ?></summary>
        <ul class="mt-3 grid gap-3">
          <?php foreach (array_slice($offers, 3, null, true) as $n => $o): ?><?= $renderOffer($o, (int) $n) ?><?php endforeach; ?>
        </ul>
      </details>
    <?php endif; ?>
    <div class="mt-3 flex flex-wrap gap-2">
      <?php if (!empty($flights['search_url'])): ?>
        <a href="<?= e((string) $flights['search_url']) ?>" rel="noopener noreferrer" target="_blank" class="btn-ghost text-sm"><?= icon('external-link', 'size-4') ?><?= e(t('Mira-ho a Google Flights')) ?><span class="sr-only"> <?= e(t('(s\'obre en una pestanya nova)')) ?></span></a>
      <?php endif; ?>
      <?php if ($canSearchFlights && !$expired): ?><?= $searchForm(t('Torna a buscar'), 'btn-ghost text-sm') ?><?php endif; ?>
    </div>
  <?php endif; ?>
</section>
