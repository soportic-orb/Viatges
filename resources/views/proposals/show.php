<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed> $p */
/** @var array<string, mixed> $card */
/** @var list<array<string, mixed>> $moveTargets */
/** @var array{up: int, down: int, mine: int}|null $votes */
/** @var bool $canRate */
/** @var array<string, mixed>|null $done */
/** @var list<array<string, mixed>> $items */
/** @var array<string, mixed>|null $composition */
/** @var array{watch: array<string, mixed>|null, votes: array{up: int, down: int, mine: int}, defaultThreshold: int}|null $follow */
/** @var array<string, array{value: float, weight: int, label: string}> $breakdown */
/** @var list<array<string, mixed>> $shares */
/** @var bool $isAdmin */
/** @var array<int, string> $shareTargets */
/** @var string|null $origin */
/** @var array<string, mixed>|null $flights Llista de vols desada (0.17.0) */
/** @var bool $canSearchFlights */
/** @var bool $canBook Es pot reservar hotel i vols (0.18.0) */
/** @var list<array<string, mixed>> $bookings Reserves d'aquesta proposta */
use App\Services\Engine\ProposalPresenter;

$view->extends('layouts.app', ['title' => $card['name']]);
$view->start('head');
echo $view->partial('partials.map-assets');
$view->end();
$byKind = ['transport' => [], 'lodging' => [], 'activity' => [], 'day' => []];
$byId = [];
foreach ($items as $it) {
    $byKind[$it['kind']][] = $it;
    $byId[(int) $it['id']] = $it;
}
$recommendedId = (int) ($composition['lodging']['item_id'] ?? 0);
if ($recommendedId === 0) {
    foreach ($byKind['lodging'] as $l) {
        if (!empty($l['data']['included_in_total'])) {
            $recommendedId = (int) $l['id'];
            break;
        }
    }
}
$lodgingTypes = catalog('lodging_types') + ['vacation_rental' => t('Apartament turístic')];
$included = array_values(array_filter(array_merge($byKind['transport'], $byKind['lodging']),
    static fn (array $it): bool => $it['kind'] === 'transport' || !empty($it['data']['included_in_total'])));
$self = '/propostes/' . (int) $p['id'];
$priceLine = static function (array $it): string {
    if ($it['price_cents'] === null) {
        return '';
    }
    return format_eur((int) $it['price_cents']);
};
?>
<section class="card on-dark bg-dark" aria-labelledby="titol-proposta">
  <div class="relative">
    <?= $view->partial('components.photo', ['photo' => $card['photo'], 'name' => (string) $p['destination_name'], 'class' => 'aspect-[4/3] sm:aspect-[21/9]', 'fallbackLabel' => false]) ?>
    <div class="hero-overlay pointer-events-none absolute inset-0"></div>
    <div class="pointer-events-none absolute inset-x-0 bottom-0 p-5 pb-10 sm:p-8 sm:pb-12">
      <p class="kicker"><?= e($card['kicker']) ?><?= $p['status'] === 'saved' ? ' · ' . e(t('Guardada')) : '' ?></p>
      <h1 id="titol-proposta" class="mt-1 text-4xl text-on-dark sm:text-5xl"><em><?= e($p['destination_name']) ?></em><?php if ($card['theme'] !== ''): ?><span class="mt-2 block font-sans text-xl font-semibold text-on-dark-soft sm:text-2xl"><?= e($card['theme']) ?></span><?php endif; ?></h1>
      <p class="mt-2 text-on-dark-soft"><?= e($card['dates']) ?></p>
    </div>
  </div>
  <div class="flex flex-wrap items-center justify-between gap-4 p-5 sm:px-8">
    <dl class="grid grid-cols-2 gap-x-8 gap-y-3 text-sm sm:flex sm:flex-wrap">
      <div><dt class="text-on-dark-soft"><?= e(t('Trajecte')) ?></dt><dd class="flex items-center gap-1 font-semibold text-on-dark"><?= icon($card['transport_icon'], 'size-4') ?><?= e($card['transport']) ?></dd></div>
      <div><dt class="text-on-dark-soft"><?= e(t('Allotjament')) ?></dt><dd class="font-semibold text-on-dark"><?= e($card['lodging']) ?></dd></div>
      <div><dt class="text-on-dark-soft"><?= e(t('Activitats')) ?></dt><dd class="font-semibold text-on-dark"><?= e($card['activities']) ?></dd></div>
      <div><dt class="text-on-dark-soft"><?= e(t('Encaix')) ?></dt><dd class="font-semibold text-on-dark"><?= e($card['fit']) ?>%</dd></div>
      <div><dt class="text-on-dark-soft"><?= e(t($p['total_is_estimate'] ? 'Total estimat' : 'Total')) ?></dt><dd class="font-display text-2xl font-semibold text-on-dark"><?= e(format_eur((int) $p['total_cents'])) ?></dd></div>
    </dl>
    <?php if ($p['status'] !== 'discarded'): ?>
      <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
        <form method="post" action="<?= e($self) ?>/guarda">
          <?= csrf_field() ?>
          <input type="hidden" name="back" value="<?= e($self) ?>">
          <button type="submit" class="<?= $p['status'] === 'saved' ? 'btn-on-dark' : 'btn-primary' ?>" aria-pressed="<?= $p['status'] === 'saved' ? 'true' : 'false' ?>">
            <?= icon($p['status'] === 'saved' ? 'bookmark-filled' : 'bookmark', 'size-4') ?><?= e(t($p['status'] === 'saved' ? 'Guardada' : 'Guarda')) ?>
          </button>
        </form>
        <?php if ((string) $p['ends_on'] >= date('Y-m-d')): $planned = !empty($p['planned_at']); ?>
          <form method="post" action="<?= e($self) ?>/ho-farem">
            <?= csrf_field() ?>
            <input type="hidden" name="back" value="<?= e($self) ?>">
            <button type="submit" class="<?= $planned ? 'btn-on-dark' : 'btn-primary' ?>" aria-pressed="<?= $planned ? 'true' : 'false' ?>">
              <?= icon($planned ? 'circle-check' : 'confetti', 'size-4') ?><?= e(t($planned ? 'Ho farem' : 'Genial, ho farem!')) ?>
            </button>
          </form>
        <?php endif; ?>
        <?php if ($p['status'] !== 'saved'): ?>
          <?= $view->partial('components.discard-dialog', ['id' => (int) $p['id'], 'name' => (string) $p['destination_name'], 'back' => '/',
              'compact' => false, 'buttonClass' => 'btn-on-dark']) ?>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php if ($votes !== null || $canRate): ?>
  <section class="panel mt-6" aria-labelledby="opinio">
    <h2 id="opinio" class="text-base font-semibold"><?= e(t('Què en pensa la família?')) ?></h2>
    <?php if ($votes !== null): ?>
      <div class="mt-2 flex flex-wrap gap-2">
        <?php foreach ([1 => ['heart', t('M\'agrada'), $votes['up']], -1 => ['thumb-down', t('No m\'agrada'), $votes['down']]] as $value => [$ic, $label, $count]): ?>
          <form method="post" action="<?= e($self) ?>/vota">
            <?= csrf_field() ?>
            <input type="hidden" name="value" value="<?= e($value) ?>">
            <input type="hidden" name="back" value="<?= e($self) ?>">
            <button type="submit" class="chip" aria-pressed="<?= $votes['mine'] === $value ? 'true' : 'false' ?>"><?= icon($ic, 'size-4') ?><?= e($label) ?> <span class="font-bold"><?= e($count) ?></span><span class="sr-only"> <?= e(tn('vot', 'vots', (int) $count)) ?></span></button>
          </form>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if ($canRate): $rating = $done !== null && $done['rating'] !== null ? (int) $done['rating'] : null; ?>
      <form method="post" action="<?= e($self) ?>/fet" class="mt-5 grid gap-3 border-t border-line pt-4">
        <?= csrf_field() ?>
        <input type="hidden" name="back" value="<?= e($self) ?>">
        <p class="font-semibold"><?= e(t($done !== null ? 'L\'heu fet: la vostra valoració' : 'L\'heu fet? Valoreu-lo')) ?></p>
        <fieldset class="fieldset">
          <legend class="field-label"><?= e(t('Valoració')) ?></legend>
          <div class="flex flex-wrap gap-2">
            <?php for ($i = 1; $i <= 5; $i++): ?>
              <label class="chip cursor-pointer">
                <input type="radio" name="rating" value="<?= e($i) ?>" class="size-4 accent-[var(--accent-btn)]"<?= $rating === $i ? ' checked' : '' ?>>
                <?= e(tn(':n estrella', ':n estrelles', $i)) ?>
              </label>
            <?php endfor; ?>
          </div>
        </fieldset>
        <div>
          <label class="field-label" for="nota-valoracio"><?= e(t('Nota de valoració')) ?></label>
          <textarea class="field-input" id="nota-valoracio" name="note" rows="3" maxlength="500" aria-describedby="nota-valoracio-ajuda"><?= e((string) ($done['note'] ?? '')) ?></textarea>
          <p id="nota-valoracio-ajuda" class="field-help"><?= e(t('Què us va agradar i què no? L\'assistent ho llegeix per encertar les properes propostes. No hi poseu noms ni dades personals.')) ?></p>
        </div>
        <div><button type="submit" class="btn-primary"><?= icon('star', 'size-4') ?><?= e(t($done !== null ? 'Desa la valoració' : 'L\'hem fet: desa la valoració')) ?></button></div>
      </form>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($moveTargets !== []): ?>
  <section class="panel mt-6" aria-labelledby="moure">
    <h2 id="moure" class="text-base font-semibold"><?= e(t('Us aniria millor en unes altres dates?')) ?></h2>
    <p class="mt-1 text-sm text-ink-soft"><?= e(t('Moveu-la a un altre període de disponibilitat: tornarem a consultar el trajecte, l\'allotjament i les activitats per a les noves dates.')) ?></p>
    <form method="post" action="<?= e($self) ?>/moure" class="mt-3 flex flex-wrap items-end gap-3">
      <?= csrf_field() ?>
      <div>
        <label class="field-label" for="moure-periode"><?= e(t('Període')) ?></label>
        <select class="field-select" id="moure-periode" name="window_id">
          <?php foreach ($moveTargets as $w): ?>
            <option value="<?= e($w['id']) ?>"><?= e(t($w['kind'] === 'trip' ? 'Viatge' : 'Escapada')) ?> · <?= e(format_date((string) $w['starts_on'])) ?><?php if ($w['starts_on'] !== $w['ends_on']): ?> – <?= e(format_date((string) $w['ends_on'])) ?><?php endif; ?><?= !empty($w['note']) ? ' · ' . e($w['note']) : '' ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="btn-ghost"><?= icon('calendar', 'size-4') ?><?= e(t('Mou i recalcula')) ?></button>
    </form>
  </section>
<?php endif; ?>

<?php if ($follow !== null):
  $w = $follow['watch'];
  $watching = $w !== null && (int) $w['is_active'] === 1;
  $currentThreshold = $w !== null ? (int) $w['threshold_pct'] : $follow['defaultThreshold'];
  ?>
  <section class="panel mt-6 flex flex-wrap items-end justify-between gap-4" aria-labelledby="seguiment">
    <h2 id="seguiment" class="sr-only"><?= e(t('Vigilància del preu')) ?></h2>
    <div class="flex flex-wrap items-end gap-3">
      <form method="post" action="<?= e($self) ?>/vigila" class="flex flex-wrap items-end gap-3">
        <?= csrf_field() ?>
        <input type="hidden" name="back" value="<?= e($self) ?>">
        <div>
          <label class="field-label" for="llindar"><?= e(t('Avisa\'m si el preu baixa com a mínim')) ?></label>
          <select class="field-select" id="llindar" name="threshold_pct">
            <?php foreach ([5, 10, 15, 20, 25, 30] as $v): ?><option value="<?= e($v) ?>"<?= $v === $currentThreshold ? ' selected' : '' ?>><?= e($v) ?> %</option><?php endforeach; ?>
          </select>
        </div>
        <button type="submit" class="<?= $watching ? 'btn-ghost' : 'btn-primary' ?>"><?= icon('bell', 'size-4') ?><?= e(t($watching ? 'Desa el llindar' : 'Vigila el preu')) ?></button>
      </form>
      <?php if ($watching): ?>
        <form method="post" action="<?= e($self) ?>/deixa-de-vigilar">
          <?= csrf_field() ?>
          <input type="hidden" name="back" value="<?= e($self) ?>">
          <button type="submit" class="btn-ghost"><?= icon('bell-off', 'size-4') ?><?= e(t('Deixa de vigilar')) ?></button>
        </form>
      <?php endif; ?>
    </div>
    <p class="w-full text-sm text-ink-soft"><?= $watching ? e(t('Vigiles el preu des de :price.', ['price' => format_eur((int) $w['baseline_cents'])])) . ' ' : '' ?><a href="/guardats"><?= e(t('Mira l\'historial de preus i les altres guardades')) ?></a></p>
  </section>
<?php endif; ?>

<?php if ($p['status'] === 'discarded'): ?>
  <div class="panel mt-6 flex flex-wrap items-center justify-between gap-3" role="status">
    <p><?= e(t('Heu descartat aquesta proposta.')) ?></p>
    <form method="post" action="<?= e($self) ?>/restaura">
      <?= csrf_field() ?>
      <input type="hidden" name="back" value="<?= e($self) ?>">
      <button type="submit" class="btn-ghost"><?= icon('refresh', 'size-4') ?><?= e(t('Recupera-la')) ?></button>
    </form>
  </div>
<?php endif; ?>

<div class="mt-8 grid gap-8 lg:grid-cols-[minmax(0,1fr)_22rem]">
  <div class="min-w-0">
    <?php $whyNow = (string) (localized($p, 'why_now') ?? ''); ?>
    <?php if ($whyNow !== ''): ?>
      <?php $season = \App\Services\Engine\ProposalPresenter::season($p); ?>
      <aside class="panel mb-8 flex gap-3" aria-labelledby="per-que-ara">
        <span class="mt-1 shrink-0 text-accent-ink"><?= icon($season['icon'], 'size-6') ?></span>
        <div>
          <p class="kicker"><?= e($season['label']) ?></p>
          <h2 id="per-que-ara" class="mt-1 text-lg font-semibold"><?= e(t('Per què ara')) ?></h2>
          <p class="mt-1 text-ink-soft"><?= e($whyNow) ?></p>
        </div>
      </aside>
    <?php endif; ?>
    <section aria-labelledby="pla">
      <h2 id="pla" class="section-title"><?= e(t('Per què us el proposo')) ?></h2>
      <?php if ($p['compose_status'] === 'done' && is_array($composition)): ?>
        <p class="mt-3 max-w-3xl"><?= e((string) localized($composition, 'why')) ?></p>
        <?php // Plegat per defecte (0.19.0): <details> natiu, amb teclat i lector de pantalla; els mapes s'inicien en obrir-lo. ?>
        <details class="collapsible mt-8" id="pla-dia-a-dia">
          <summary class="collapsible-summary">
            <span>
              <span class="block font-display text-xl"><?= e(t('Pla dia a dia')) ?></span>
              <span class="block text-sm text-ink-soft"><?= e(tn(':n dia', ':n dies', count($byKind['day']))) ?></span>
            </span>
            <span class="collapsible-hint"><span class="collapsible-closed"><?= e(t('Mostra el pla')) ?></span><span class="collapsible-open"><?= e(t('Amaga el pla')) ?></span><?= icon('chevron-down', 'collapsible-arrow size-5') ?></span>
          </summary>
        <?php if (\App\Services\Engine\ComposeService::isDetailed($composition)): ?>
          <?= $view->partial('proposals._plan', ['days' => $byKind['day'], 'composition' => $composition,
              'center' => $p['lat'] !== null && $p['lon'] !== null ? ['lat' => (float) $p['lat'], 'lon' => (float) $p['lon']] : null]) ?>
        <?php else: ?>
          <ol class="mt-3 grid gap-3">
            <?php foreach ($byKind['day'] as $day): ?>
              <li class="panel">
                <p class="kicker"><?= e(t('Dia :n', ['n' => (int) $day['day_number']])) ?></p>
                <h4 class="mt-1 text-lg font-semibold"><?= e((string) (localized($day['data'] ?? [], 'title') ?: $day['title'])) ?></h4>
                <p class="mt-1 text-ink-soft"><?= e((string) localized($day['data'] ?? [], 'summary')) ?></p>
                <?php $acts = array_filter(array_map(static fn ($id) => $byId[(int) $id] ?? null, (array) ($day['data']['activity_item_ids'] ?? []))); ?>
                <?php if ($acts !== []): ?>
                  <ul class="mt-2 flex flex-wrap gap-2">
                    <?php foreach ($acts as $a): ?><li class="tag"><?= icon('ticket', 'size-4') ?><?= e($a['title']) ?></li><?php endforeach; ?>
                  </ul>
                <?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ol>
        <?php endif; ?>
        </details>
        <?php if (!empty($composition['tips'])): ?>
          <h3 class="mt-8 text-xl"><?= e(t('Consells')) ?></h3>
          <ul class="mt-2 list-disc pl-5 text-ink-soft">
            <?php foreach ((array) localized($composition, 'tips') as $tip): ?><li><?= e($tip) ?></li><?php endforeach; ?>
          </ul>
        <?php endif; ?>
      <?php elseif ($p['compose_status'] === 'failed'): ?>
        <p class="mt-3 text-ink-soft"><?= e((string) localized($p, 'reason')) ?></p>
        <div class="panel mt-4">
          <p><?= e(t('Ara mateix no s\'ha pogut preparar el pla dia a dia.')) ?></p>
          <form method="post" action="/propostes/<?= e($p['id']) ?>/composa" class="mt-3">
            <?= csrf_field() ?>
            <button type="submit" class="btn-primary"><?= icon('refresh', 'size-4') ?><?= e(t('Torna-ho a provar')) ?></button>
          </form>
        </div>
      <?php else: ?>
        <p class="mt-3 text-ink-soft"><?= e((string) localized($p, 'reason')) ?></p>
        <?= $view->partial('proposals._progress', ['url' => '/propostes/' . (int) $p['id'] . '/estat',
            'status' => ['progress' => 50, 'label' => t('Preparant el pla dia a dia')], 'heading' => t('Preparant el pla dia a dia')]) ?>
      <?php endif; ?>
    </section>

    <?php if ($bookings !== []): ?>
      <section class="panel mt-10" aria-labelledby="reserves-proposta">
        <h2 id="reserves-proposta" class="section-title"><?= e(t('Reserves d\'aquest viatge')) ?></h2>
        <ul class="mt-3 grid gap-2">
          <?php foreach ($bookings as $bk): ?>
            <li class="flex flex-wrap items-center justify-between gap-3">
              <a href="/reserves/<?= (int) $bk['id'] ?>" class="flex min-h-11 items-center gap-2 font-semibold"><?= icon($bk['kind'] === 'flight' ? 'plane' : 'bed', 'size-4') ?><?= e((string) $bk['title']) ?></a>
              <span class="flex items-center gap-3"><?= $view->partial('bookings._status', ['status' => (string) $bk['status']]) ?><span class="font-semibold"><?= e(format_eur((int) $bk['amount_cents'], true)) ?></span></span>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>

    <?php if ($canChooseTravelers): ?>
      <?= $view->partial('proposals._travelers', ['p' => $p, 'travelers' => $travelers, 'travelerIds' => $travelerIds]) ?>
    <?php endif; ?>
    <?= $view->partial('proposals._flights', ['p' => $p, 'flights' => $flights, 'canSearchFlights' => $canSearchFlights, 'self' => $self, 'canBook' => $canBook]) ?>

    <section class="mt-10" id="on-dormir" aria-labelledby="allotjament">
      <h2 id="allotjament" class="section-title"><?= e(t('On dormir')) ?></h2>
      <?php if ($byKind['lodging'] === []): ?>
        <p class="mt-3 text-ink-soft"><?= e(t('No s\'han trobat allotjaments per a aquestes dates.')) ?></p>
      <?php else: ?>
        <ul class="mt-3 grid gap-3">
          <?php
          // Fins a 10 opcions (0.17.0): les 3 primeres (i la recomanada) a la vista, la resta darrere de «Mostra'n més».
          $lodgingVisible = []; $lodgingMore = [];
          foreach ($byKind['lodging'] as $pos => $l) {
              if ($pos < 3 || (int) $l['id'] === $recommendedId) { $lodgingVisible[] = $l; } else { $lodgingMore[] = $l; }
          }
          $lodgingVars = ['recommendedId' => $recommendedId, 'lodgingTypes' => $lodgingTypes, 'composition' => $composition, 'priceLine' => $priceLine, 'canBook' => $canBook, 'self' => $self];
          ?>
          <?php foreach ($lodgingVisible as $l): ?><?= $view->partial('proposals._lodging-option', ['l' => $l] + $lodgingVars) ?><?php endforeach; ?>
        </ul>
        <?php if ($lodgingMore !== []): ?>
          <details class="mt-3">
            <summary class="btn-ghost cursor-pointer list-none text-sm"><?= icon('plus', 'size-4') ?><?= e(t('Mostra\'n :n més', ['n' => count($lodgingMore)])) ?></summary>
            <ul class="mt-3 grid gap-3">
              <?php foreach ($lodgingMore as $l): ?><?= $view->partial('proposals._lodging-option', ['l' => $l] + $lodgingVars) ?><?php endforeach; ?>
            </ul>
          </details>
        <?php endif; ?>
      <?php endif; ?>
      <?php if ($canBook && $p['lat'] !== null): ?>
        <a href="<?= e($self) ?>/hotels" class="btn-ghost mt-3 text-sm"><?= icon('search', 'size-4') ?><?= e(t('Altres hotels per reservar')) ?></a>
      <?php endif; ?>
    </section>

    <section class="mt-10" aria-labelledby="activitats">
      <h2 id="activitats" class="section-title"><?= e(t('Activitats per a la seva edat')) ?></h2>
      <?php if ($byKind['activity'] === []): ?>
        <p class="mt-3 text-ink-soft"><?= e(t('No s\'han trobat activitats a la zona.')) ?></p>
      <?php else: ?>
        <ul class="mt-3 grid gap-2 sm:grid-cols-2">
          <?php foreach ($byKind['activity'] as $a): ?>
            <li class="panel py-3">
              <p class="font-semibold"><?php if ($a['booking_url']): ?><a href="<?= e($a['booking_url']) ?>" rel="noopener" target="_blank"><?= e($a['title']) ?></a><?php else: ?><?= e($a['title']) ?><?php endif; ?></p>
              <p class="text-sm text-ink-soft">
                <?= e(t(!empty($a['data']['is_free']) ? 'Gratuïta' : 'De pagament')) ?>
                <?php if (!empty($a['data']['duration_min'])): ?> · <?= e(t('uns :duration', ['duration' => ProposalPresenter::minutes((int) $a['data']['duration_min'])])) ?><?php endif; ?>
              </p>
            </li>
          <?php endforeach; ?>
        </ul>
        <p class="mt-2 text-xs text-ink-soft"><?= e(t('Dades de llocs:')) ?> <?= e($byKind['activity'][0]['data']['attribution'] ?? '© OpenStreetMap contributors (ODbL)') ?></p>
      <?php endif; ?>
    </section>

    <section class="mt-10" aria-labelledby="compartir" x-data="modal" data-open="<?= field_error('target') ? '1' : '0' ?>">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 id="compartir" class="section-title"><?= e(t('Compartir amb altres famílies')) ?></h2>
        <?php if ($isAdmin && $shareTargets !== [] && $p['status'] !== 'discarded'): ?>
          <button type="button" class="btn-primary" @click="show"><?= icon('share', 'size-4') ?><?= e(t('Comparteix')) ?></button>
        <?php endif; ?>
      </div>
      <?php if ($origin !== null): ?>
        <p class="mt-2 text-sm text-ink-soft"><?= e(t('És una còpia d\'una proposta compartida per :family, recalculada amb les vostres dades.', ['family' => $origin])) ?></p>
      <?php endif; ?>
      <?php if ($shares === []): ?>
        <p class="mt-3 text-ink-soft">
          <?= e(t('No l\'heu compartida amb ningú.')) ?>
          <?php if (!$isAdmin): ?><?= e(t('Només els administradors de la família la poden compartir.')) ?><?php endif; ?>
        </p>
      <?php else: ?>
        <ul class="mt-4 grid gap-4">
          <?php foreach ($shares as $sh): ?>
            <li class="panel" id="fil-<?= e($sh['id']) ?>">
              <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                  <p class="kicker"><?= e(t('Compartida amb')) ?></p>
                  <h3 class="mt-1 text-lg font-semibold"><?= e($sh['target_family_id'] === null ? t('Totes les famílies') : $sh['target_name']) ?></h3>
                  <p class="text-sm text-ink-soft">
                    <?= e(t(match (true) {
                        $sh['can_clone'] && $sh['can_comment'] => 'Poden veure-la, clonar-la i comentar-la.',
                        (bool) $sh['can_clone'] => 'Poden veure-la i clonar-la.',
                        (bool) $sh['can_comment'] => 'Poden veure-la i comentar-la.',
                        default => 'Poden veure-la.',
                    })) ?>
                  </p>
                </div>
                <?php if ($isAdmin): ?>
                  <form method="post" action="/comparticions/<?= e($sh['id']) ?>/revoca" x-data="confirmSubmit"
                    data-message="<?= e(t('Vols deixar de compartir-la? L\'altra família hi perdrà l\'accés de seguida.')) ?>" @submit="confirm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="back" value="<?= e($self) ?>">
                    <button type="submit" class="btn-ghost text-sm"><?= icon('x', 'size-4') ?><?= e(t('Deixa de compartir')) ?><span class="sr-only"> <?= e(t('amb :name', ['name' => $sh['target_name'] ?? t('totes les famílies')])) ?></span></button>
                  </form>
                <?php endif; ?>
              </div>
              <h4 class="mt-4 text-base font-semibold"><?= e(t('Comentaris')) ?></h4>
              <?php if ($sh['threads'] === []): ?>
                <p class="mt-3 text-sm text-ink-soft"><?= e(t('Encara no hi ha comentaris. Cada família que la vegi conversarà només amb vosaltres.')) ?></p>
              <?php endif; ?>
              <?php foreach ($sh['threads'] as $th): ?>
                <?php if ($sh['target_family_id'] === null): ?>
                  <h5 class="mt-5 text-sm font-semibold"><?= e(t('Conversa amb :family', ['family' => $th['family_name']])) ?></h5>
                <?php endif; ?>
                <?= $view->partial('sharing._thread', ['thread' => $th['comments'], 'shareId' => $sh['id'], 'threadFamily' => $th['family_id'],
                    'canPost' => $th['can_post'], 'back' => $self . '#fil-' . $sh['id']]) ?>
              <?php endforeach; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>

      <?php if ($isAdmin && $shareTargets !== []): ?>
        <dialog x-ref="dialog" class="m-auto w-[min(32rem,calc(100%-2rem))] rounded-card border border-line bg-surface p-0 text-ink backdrop:bg-black/50" aria-labelledby="titol-compartir">
          <form method="post" action="<?= e($self) ?>/comparteix" class="grid gap-4 p-6">
            <?= csrf_field() ?>
            <div class="flex items-start justify-between gap-3">
              <h2 id="titol-compartir" class="text-xl"><?= th('Comparteix :name', ['name' => '<em>' . e($p['destination_name']) . '</em>']) ?></h2>
              <button type="button" class="btn-ghost w-11 shrink-0 px-0" @click="hide" aria-label="<?= e(t('Tanca')) ?>"><?= icon('x', 'size-5') ?></button>
            </div>
            <?= $view->partial('components.select', ['name' => 'target', 'label' => t('Amb quina família'), 'required' => true, 'empty' => t('Tria una família'),
                'options' => ['totes' => t('Totes les famílies')] + $shareTargets]) ?>
            <fieldset class="fieldset">
              <legend class="field-label"><?= e(t('Què hi poden fer, a més de veure-la')) ?></legend>
              <label class="check"><input type="checkbox" name="can_clone" value="1" checked> <?= e(t('Clonar-la i recalcular-la per a la seva família')) ?></label>
              <label class="check"><input type="checkbox" name="can_comment" value="1" checked> <?= e(t('Comentar-la')) ?></label>
            </fieldset>
            <p class="text-sm text-ink-soft"><?= e(t('Veuran la destinació, la durada, el transport, els allotjaments, les activitats i els vostres preus com a referència. Mai les dates, els viatgers, les edats, el calendari ni el pressupost.')) ?></p>
            <div class="flex flex-wrap gap-2">
              <button type="submit" class="btn-primary"><?= icon('share', 'size-4') ?><?= e(t('Comparteix')) ?></button>
              <button type="button" class="btn-ghost" @click="hide"><?= e(t('Cancel·la')) ?></button>
            </div>
          </form>
        </dialog>
      <?php endif; ?>
    </section>
  </div>

  <aside class="grid content-start gap-6">
    <section class="panel" aria-labelledby="preu">
      <h2 id="preu" class="text-xl"><?= e(t('Desglossament del preu')) ?></h2>
      <dl class="mt-3 grid gap-3 text-sm">
        <?php foreach ($included as $it): $itMethod = ProposalPresenter::itemMethod($it); ?>
          <div class="flex items-start justify-between gap-3">
            <dt class="min-w-0">
              <span class="flex items-center gap-1 font-semibold"><?= icon($it['kind'] === 'transport' ? (ProposalPresenter::MODE_ICONS[$it['data']['mode'] ?? ''] ?? 'route-2') : 'bed', 'size-4 shrink-0') ?><?= e(ProposalPresenter::itemTitle($it)) ?></span>
              <span class="block">
                <?php if ($it['price_kind'] === 'consulted'): ?><?= e(t('Consultat el :date', ['date' => format_datetime($it['consulted_at'])])) ?>
                <?php else: ?><?= e($itMethod !== null ? t('Estimat: :method', ['method' => $itMethod]) : t('Estimat')) ?><?php endif; ?>
              </span>
              <?php if ($it['kind'] === 'transport' && $it['booking_url']): ?><a href="<?= e($it['booking_url']) ?>" rel="noopener noreferrer" target="_blank" class="inline-flex min-h-11 items-center gap-1"><?= e(t('Mira-ho al proveïdor')) ?><?= icon('external-link', 'size-4') ?></a><?php endif; ?>
            </dt>
            <dd class="shrink-0 font-semibold"><?= e($priceLine($it)) ?></dd>
          </div>
        <?php endforeach; ?>
      </dl>
      <div class="mt-4 flex items-end justify-between border-t border-line pt-3">
        <p class="text-sm text-ink-soft"><?= e(t($p['total_is_estimate'] ? 'Total estimat' : 'Total')) ?></p>
        <p class="font-display text-3xl font-semibold"><?= e(format_eur((int) $p['total_cents'])) ?></p>
      </div>
      <p class="mt-2 text-xs text-ink-soft"><?= e(t('Inclou el trajecte i l\'allotjament recomanat; les alternatives tenen el preu a «On dormir». Àpats no inclosos. No reservem ni cobrem res: els enllaços porten a la web del proveïdor.')) ?></p>
    </section>

    <?php if ($breakdown !== []): ?>
      <section class="panel" aria-labelledby="encaix">
        <h2 id="encaix" class="text-xl"><?= e(t('Encaix: :score%', ['score' => (int) $p['score']])) ?></h2>
        <ul class="mt-3 grid gap-3 text-sm">
          <?php foreach ($breakdown as $b): ?>
            <li>
              <div class="flex justify-between gap-2"><span><?= e(t((string) $b['label'])) ?></span><span class="font-semibold"><?= (int) round($b['value'] * 100) ?>%</span></div>
              <progress class="progress-bar mt-1 h-2" max="100" value="<?= (int) round($b['value'] * 100) ?>" aria-label="<?= e(t((string) $b['label'])) ?>"></progress>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>
  </aside>
</div>
