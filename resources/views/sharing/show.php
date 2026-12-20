<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed> $share */
/** @var array<string, mixed> $p Projecció pública */
/** @var list<array<string, mixed>> $thread */
/** @var list<array{id: int, label: string, similar: bool}> $windows */
$view->extends('layouts.app', ['title' => (string) $p['name']]);
$lodgingTypes = catalog('lodging_types') + ['vacation_rental' => t('Apartament turístic')];
$subtypes = catalog('activity_subtypes');
$ref = t('Preu de referència de :family', ['family' => $p['owner_name']]);
$self = '/compartits/' . (int) $share['id'];
?>
<section class="card on-dark bg-dark" aria-labelledby="titol-proposta">
  <div class="relative">
    <?= $view->partial('components.photo', ['photo' => $p['photo'], 'name' => (string) $p['name'], 'class' => 'aspect-[4/3] sm:aspect-[21/9]', 'fallbackLabel' => false]) ?>
    <div class="hero-overlay pointer-events-none absolute inset-0"></div>
    <div class="pointer-events-none absolute inset-x-0 bottom-0 p-5 pb-10 sm:p-8 sm:pb-12">
      <p class="kicker"><?= e(t('Compartida per :family', ['family' => $p['owner_name']])) ?></p>
      <h1 id="titol-proposta" class="mt-1 text-4xl text-on-dark sm:text-5xl"><em><?= e($p['name']) ?></em></h1>
      <p class="mt-2 text-on-dark-soft"><?= e($p['kind'] === 'trip' ? t('Viatge') : t('Escapada')) ?> · <?= e($p['duration']) ?></p>
    </div>
  </div>
  <div class="flex flex-wrap items-center justify-between gap-4 p-5 sm:px-8">
    <dl class="grid grid-cols-2 gap-x-8 gap-y-3 text-sm sm:flex sm:flex-wrap">
      <div><dt class="text-on-dark-soft"><?= e(t('Transport')) ?></dt><dd class="flex items-center gap-1 font-semibold text-on-dark"><?= icon($p['transport_icon'], 'size-4') ?><?= e($p['transport']) ?></dd></div>
      <div><dt class="text-on-dark-soft"><?= e(t('Activitats')) ?></dt><dd class="font-semibold text-on-dark"><?= e(count($p['activities'])) ?></dd></div>
      <div><dt class="text-on-dark-soft"><?= e($p['is_estimate'] ? t('Total de referència (estimat)') : t('Total de referència')) ?></dt><dd class="font-display text-2xl font-semibold text-on-dark"><?= e(format_eur((int) $p['total_cents'])) ?></dd></div>
    </dl>
    <?php if ($share['can_clone']): ?>
      <a href="#clonar" class="btn-primary"><?= icon('refresh', 'size-4') ?><?= e(t('Clona i recalcula')) ?></a>
    <?php endif; ?>
  </div>
</section>

<p class="mt-6 flex max-w-3xl items-start gap-2 text-sm text-ink-soft"><?= icon('info-circle', 'size-5 shrink-0') ?>
  <span><?= e(t('Els preus són els que va trobar :family per a la seva família i les seves dates. Per saber què us costaria a vosaltres, cloneu la proposta: es recalcula des del vostre origen, amb els vostres viatgers i les vostres dates.', ['family' => $p['owner_name']])) ?></span></p>

<div class="mt-8 grid gap-8 lg:grid-cols-[minmax(0,1fr)_22rem]">
  <div class="min-w-0">
    <?php if ($p['days'] !== []): ?>
      <section aria-labelledby="pla">
        <h2 id="pla" class="section-title"><?= e(t('Pla dia a dia')) ?></h2>
        <ol class="mt-3 grid gap-3">
          <?php foreach ($p['days'] as $day): ?>
            <li class="panel">
              <p class="kicker"><?= e(t('Dia :n', ['n' => $day['day_number']])) ?></p>
              <h3 class="mt-1 text-lg font-semibold"><?= e($day['title']) ?></h3>
              <?php if ($day['activities'] !== []): ?>
                <ul class="mt-2 flex flex-wrap gap-2">
                  <?php foreach ($day['activities'] as $a): ?><li class="tag"><?= icon('ticket', 'size-4') ?><?= e($a) ?></li><?php endforeach; ?>
                </ul>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ol>
      </section>
    <?php endif; ?>

    <section class="<?= $p['days'] !== [] ? 'mt-10' : '' ?>" aria-labelledby="allotjament">
      <h2 id="allotjament" class="section-title"><?= e(t('On van mirar de dormir')) ?></h2>
      <?php if ($p['lodging'] === []): ?>
        <p class="mt-3 text-ink-soft"><?= e(t('Sense allotjaments.')) ?></p>
      <?php else: ?>
        <ul class="mt-3 grid gap-3">
          <?php foreach ($p['lodging'] as $l): ?>
            <li class="panel">
              <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                  <p class="kicker"><?= e($lodgingTypes[$l['kind'] ?? ''] ?? t('Allotjament')) ?></p>
                  <h3 class="mt-1 text-lg font-semibold"><?= e($l['title']) ?></h3>
                  <ul class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-ink-soft">
                    <?php if (!empty($l['rating'])): ?><li class="flex items-center gap-1"><?= icon('star', 'size-4') ?><?= e(number_format((float) $l['rating'], 1, ',', '')) ?></li><?php endif; ?>
                    <?php if (!empty($l['free_cancellation'])): ?><li class="flex items-center gap-1"><?= icon('check', 'size-4') ?><?= e(t('Cancel·lació gratuïta')) ?></li><?php endif; ?>
                  </ul>
                </div>
                <?php if ($l['price_cents'] !== null): ?>
                  <div class="text-right">
                    <p class="font-display text-2xl font-semibold"><?= e(format_eur((int) $l['price_cents'])) ?></p>
                    <p class="text-xs text-ink-soft"><?= e($ref) ?></p>
                  </div>
                <?php endif; ?>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>

    <section class="mt-10" aria-labelledby="activitats">
      <h2 id="activitats" class="section-title"><?= e(t('Activitats')) ?></h2>
      <?php if ($p['activities'] === []): ?>
        <p class="mt-3 text-ink-soft"><?= e(t('Sense activitats.')) ?></p>
      <?php else: ?>
        <ul class="mt-3 grid gap-2 sm:grid-cols-2">
          <?php foreach ($p['activities'] as $a): ?>
            <li class="panel py-3">
              <p class="font-semibold"><?php if ($a['url']): ?><a href="<?= e($a['url']) ?>" rel="noopener noreferrer" target="_blank"><?= e($a['title']) ?></a><?php else: ?><?= e($a['title']) ?><?php endif; ?></p>
              <p class="text-sm text-ink-soft">
                <?= e($subtypes[$a['subtype'] ?? ''] ?? t('Activitat')) ?> · <?= e($a['is_free'] ? t('Gratuïta') : t('De pagament')) ?>
                <?php if (!empty($a['duration_min'])): ?> · <?= e(t('uns :duration', ['duration' => \App\Services\Engine\ProposalPresenter::minutes((int) $a['duration_min'])])) ?><?php endif; ?>
              </p>
            </li>
          <?php endforeach; ?>
        </ul>
        <p class="mt-2 text-xs text-ink-soft"><?= e(t('Dades de llocs: :attribution', ['attribution' => $p['activities'][0]['attribution'] ?? '© OpenStreetMap contributors (ODbL)'])) ?></p>
      <?php endif; ?>
    </section>

    <?php if ($share['can_comment'] || $thread !== []): ?>
      <section class="mt-10" aria-labelledby="comentaris">
        <h2 id="comentaris" class="section-title"><?= e(t('Comentaris amb :family', ['family' => $p['owner_name']])) ?></h2>
        <?= $view->partial('sharing._thread', ['thread' => $thread, 'shareId' => $share['id'], 'canPost' => $share['can_comment'], 'back' => $self . '#comentaris']) ?>
      </section>
    <?php endif; ?>
  </div>

  <aside class="grid content-start gap-6">
    <section class="panel" aria-labelledby="preu">
      <h2 id="preu" class="text-xl"><?= e(t('Preus de referència')) ?></h2>
      <dl class="mt-3 grid gap-3 text-sm">
        <?php foreach ($p['transport_items'] as $t): ?>
          <div class="flex items-start justify-between gap-3">
            <dt class="flex items-center gap-1 font-semibold"><?= icon(\App\Services\Engine\ProposalPresenter::MODE_ICONS[$t['mode']] ?? 'route-2', 'size-4') ?><?= e($t['label']) ?></dt>
            <dd class="font-semibold"><?= $t['price_cents'] !== null ? e(format_eur((int) $t['price_cents'])) : '' ?></dd>
          </div>
        <?php endforeach; ?>
        <?php foreach ($p['lodging'] as $l): ?>
          <?php if ($l['included_in_total']): ?>
            <div class="flex items-start justify-between gap-3">
              <dt class="flex items-center gap-1 font-semibold"><?= icon('bed', 'size-4') ?><?= e($l['title']) ?></dt>
              <dd class="font-semibold"><?= $l['price_cents'] !== null ? e(format_eur((int) $l['price_cents'])) : '' ?></dd>
            </div>
          <?php endif; ?>
        <?php endforeach; ?>
      </dl>
      <div class="mt-4 flex items-end justify-between border-t border-line pt-3">
        <p class="text-sm text-ink-soft"><?= e($p['is_estimate'] ? t('Total estimat') : t('Total')) ?></p>
        <p class="font-display text-3xl font-semibold"><?= e(format_eur((int) $p['total_cents'])) ?></p>
      </div>
      <p class="mt-2 text-xs text-ink-soft"><?= e(t('Preu de referència de :family, per a la seva família i les seves dates. No reservem ni cobrem res.', ['family' => $p['owner_name']])) ?></p>
    </section>

    <?php if ($share['can_clone']): ?>
      <section class="panel" aria-labelledby="clonar">
        <h2 id="clonar" class="text-xl"><?= e(t('Clona i recalcula')) ?></h2>
        <?php if ($windows === []): ?>
          <p class="mt-2 text-sm"><?= e(t('Per clonar-la, primer afegiu les vostres dates al calendari.')) ?></p>
          <a href="/calendari" class="btn-ghost mt-3"><?= icon('calendar-plus', 'size-4') ?><?= e(t('Afegeix dates')) ?></a>
        <?php else: ?>
          <p class="mt-2 text-sm text-ink-soft"><?= e(t('Es crea una proposta vostra amb aquesta destinació i es tornen a consultar el trajecte, l\'allotjament i les activitats per a la vostra família.')) ?></p>
          <form method="post" action="<?= e($self) ?>/clona" class="mt-4 grid gap-3">
            <?= csrf_field() ?>
            <?php
              $options = [];
              foreach ($windows as $w) {
                  $options[$w['id']] = $w['similar'] ? t(':dates (durada semblant)', ['dates' => $w['label']]) : $w['label'];
              }
            ?>
            <?= $view->partial('components.select', ['name' => 'window_id', 'label' => t('Les vostres dates'), 'options' => $options, 'required' => true]) ?>
            <button type="submit" class="btn-primary"><?= icon('refresh', 'size-4') ?><?= e(t('Clona i recalcula')) ?></button>
          </form>
        <?php endif; ?>
      </section>
    <?php endif; ?>
  </aside>
</div>
