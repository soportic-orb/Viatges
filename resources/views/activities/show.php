<?php
/**
 * Fitxa d'una activitat del catàleg: foto amb atribució, què s'hi fa i per què val la pena (guia per a
 * famílies), resum de la Viquipèdia, dades pràctiques, com arribar-hi, agenda, mapa i activitats properes.
 *
 * @var \App\Core\View $view
 * @var array<string, mixed> $a
 * @var array<string, mixed>|null $details
 * @var string|null $place
 * @var string|null $summary
 * @var string|null $summaryUrl
 * @var string|null $description
 * @var array{what: string, why: string, tip: string}|null $guide
 * @var 'ready'|'pending'|'none' $guideState
 * @var array<string, mixed>|null $photo
 * @var list<string> $hours
 * @var array{is_hidden: bool, is_favorite: bool} $flag
 * @var float|null $distance
 * @var list<array<string, mixed>> $nearby
 * @var list<array<string, mixed>> $plans
 * @var string $today
 * @var array<string, string> $subtypes
 * @var array<string, string> $kinds
 * @var array<string, mixed> $map
 * @var string $back
 */
$view->extends('layouts.app', ['title' => (string) $a['name']]);
$view->start('head');
echo $view->partial('partials.map-assets');
$view->end();
$id = (int) $a['id'];
$self = '/activitats/' . $id;
$kicker = $subtypes[$a['subtype']] ?? $kinds[$a['kind']] ?? t('Activitat');
$km = static fn (float $m): string => number_format($m / 1000, $m < 10000 ? 1 : 0, ',', '.');
$ageRange = (static function (array $a): string {
    $min = (int) $a['min_age'];
    $max = (int) $a['max_age'];
    if ($min === 0 && $max >= 99) {
        return t('Totes les edats');
    }
    return $max >= 99 ? t('A partir de :n anys', ['n' => $min]) : t('De :min a :max anys', ['min' => $min, 'max' => $max]);
})($a);
$effortLabels = ['low' => t('Esforç baix'), 'medium' => t('Esforç mitjà'), 'high' => t('Esforç alt')];
$wheelchair = ['yes' => t('Accessible amb cadira de rodes'), 'limited' => t('Accessibilitat limitada'), 'no' => t('No accessible amb cadira de rodes')];
$directions = 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode(number_format((float) $a['lat'], 6, '.', '') . ',' . number_format((float) $a['lon'], 6, '.', ''));
$osmUrl = $a['source'] === 'osm' && preg_match('#^(node|way|relation)/\d+$#', (string) $a['source_ref']) ? 'https://www.openstreetmap.org/' . $a['source_ref'] : null;
?>
<nav class="text-sm" aria-label="<?= e(t('Ruta de navegació')) ?>"><a href="/activitats"><?= e(t('Activitats')) ?></a> <span aria-hidden="true">/</span> <span class="text-ink-soft"><?= e($a['name']) ?></span></nav>

<article class="mt-4 grid gap-8 lg:grid-cols-[minmax(0,1fr)_22rem]">
  <div>
    <p class="kicker"><?= e($kicker) ?><?php if ($flag['is_favorite']): ?> · <?= e(t('Preferida')) ?><?php endif; ?></p>
    <h1 class="mt-2 text-4xl"><?= e($a['name']) ?></h1>
    <p class="mt-2 flex flex-wrap items-center gap-x-2 text-ink-soft">
      <?= icon('map-pin', 'size-5') ?>
      <?php if ($place !== null && $place !== ''): ?><span class="font-semibold text-ink"><?= e($place) ?></span><?php endif; ?>
      <?php if ($distance !== null): ?><span><?= $place ? '· ' : '' ?><?= e($distance < 1000 ? t('A menys d\'1 km de casa') : t('A :km km de casa', ['km' => $km($distance)])) ?></span><?php endif; ?>
    </p>

    <?php if ($photo !== null): ?>
      <figure class="activity-hero mt-6">
        <img src="<?= e($photo['url']) ?>" alt="<?= e($photo['title'] ?? $a['name']) ?>" decoding="async">
        <?= $view->partial('activities._photo-credit', ['photo' => $photo]) ?>
      </figure>
    <?php endif; ?>

    <?php if ($guide !== null): ?>
      <section class="mt-8" aria-labelledby="que-s-hi-fa">
        <h2 id="que-s-hi-fa" class="section-title"><?= th('Què s\'hi :em', ['em' => '<em>' . e(t('fa')) . '</em>']) ?></h2>
        <p class="mt-3 text-lg"><?= e($guide['what']) ?></p>
        <h3 class="mt-6 text-xl"><?= e(t('Per què val la pena amb nens')) ?></h3>
        <p class="mt-2"><?= e($guide['why']) ?></p>
        <?php if ($guide['tip'] !== ''): ?>
          <p class="panel mt-4 flex items-start gap-3"><span class="text-accent-ink"><?= icon('sparkles') ?></span><span><strong><?= e(t('Consell')) ?>:</strong> <?= e($guide['tip']) ?></span></p>
        <?php endif; ?>
        <p class="mt-2 text-xs text-ink-soft"><?= e(t('Text redactat amb IA a partir de la Viquipèdia, Wikidata i OpenStreetMap. Comproveu horaris i preus a la web del lloc.')) ?></p>
      </section>
    <?php elseif ($guideState === 'pending'): ?>
      <p class="panel mt-8 flex items-start gap-3" role="status"><span class="text-accent-ink"><?= icon('info-circle') ?></span><?= e(t('Estem preparant la fitxa per a famílies d\'aquesta activitat. Torneu-hi d\'aquí a un minut.')) ?></p>
    <?php endif; ?>

    <?php if ($summary !== null || $description !== null): ?>
      <section class="mt-8" aria-labelledby="sobre-el-lloc">
        <h2 id="sobre-el-lloc" class="section-title"><?= th('Sobre el :em', ['em' => '<em>' . e(t('lloc')) . '</em>']) ?></h2>
        <?php if ($description !== null && $description !== ''): ?><p class="mt-3 font-semibold"><?= e($description) ?></p><?php endif; ?>
        <?php if ($summary !== null): ?>
          <?php foreach (preg_split("/\n+/", $summary) ?: [] as $paragraph): ?>
            <p class="mt-3"><?= e($paragraph) ?></p>
          <?php endforeach; ?>
          <?php if ($summaryUrl !== null): ?>
            <p class="mt-2 text-xs text-ink-soft"><?= th('Font: :link (CC BY-SA 4.0).', ['link' => '<a href="' . e($summaryUrl) . '" rel="noopener noreferrer" target="_blank">' . e(t('Viquipèdia')) . '</a>']) ?></p>
          <?php endif; ?>
        <?php endif; ?>
      </section>
    <?php elseif ($guide === null && $guideState !== 'pending'): ?>
      <p class="panel mt-8"><?= e(t('Encara no tenim cap descripció d\'aquest lloc. Podeu consultar-ne la web o veure\'l al mapa.')) ?></p>
    <?php endif; ?>

    <section class="mt-8" aria-labelledby="mapa-activitat-titol">
      <h2 id="mapa-activitat-titol" class="section-title"><?= th('On :em', ['em' => '<em>' . e(t('és')) . '</em>']) ?></h2>
      <div class="mt-3">
        <?= $view->partial('components.map', ['id' => 'mapa-activitat', 'class' => 'map-sm', 'label' => t('Mapa de :name i activitats properes', ['name' => $a['name']]), 'data' => $map]) ?>
      </div>
    </section>

    <?php if ($nearby !== []): ?>
      <section class="mt-8" aria-labelledby="properes">
        <h2 id="properes" class="section-title"><?= th('A :em', ['em' => '<em>' . e(t('prop')) . '</em>']) ?></h2>
        <ul class="mt-3 grid gap-2 sm:grid-cols-2">
          <?php foreach ($nearby as $i => $n): ?>
            <li><a href="/activitats/<?= e($n['id']) ?>" class="flex items-center justify-between gap-3 rounded-card border border-line bg-surface p-3 no-underline hover:bg-surface-alt">
              <span class="flex items-start gap-3"><span class="map-number" aria-hidden="true"><?= $i + 1 ?></span><span><span class="block font-semibold"><?= e($n['name']) ?></span><span class="text-sm text-ink-soft"><?= e($subtypes[$n['subtype']] ?? t('Activitat')) ?><?= !empty($n['place_name']) ? ' · ' . e($n['place_name']) : '' ?></span></span></span>
              <span class="shrink-0 text-sm text-ink-soft"><?= e(t(':km km', ['km' => $km((float) $n['distance_m'])])) ?></span>
            </a></li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>
  </div>

  <aside class="space-y-6">
    <section class="panel" aria-labelledby="dades-practiques">
      <h2 id="dades-practiques" class="text-xl"><?= e(t('Dades pràctiques')) ?></h2>
      <ul class="mt-3 space-y-2 text-sm">
        <li class="flex items-start gap-2"><?= icon('users-group', 'size-4 mt-0.5') ?><?= e($ageRange) ?></li>
        <?php if (!empty($a['effort'])): ?><li class="flex items-start gap-2"><?= icon('walk', 'size-4 mt-0.5') ?><?= e($effortLabels[$a['effort']] ?? '') ?></li><?php endif; ?>
        <li class="flex items-start gap-2"><?= icon('coin-euro', 'size-4 mt-0.5') ?><?= e((int) $a['is_free'] === 1 ? t('Gratuïta') : t('Pot ser de pagament')) ?></li>
        <?php if (isset($wheelchair[$a['wheelchair'] ?? ''])): ?><li class="flex items-start gap-2"><?= icon('info-circle', 'size-4 mt-0.5') ?><?= e($wheelchair[$a['wheelchair']]) ?></li><?php endif; ?>
        <li class="flex items-start gap-2"><?= icon('clock', 'size-4 mt-0.5') ?>
          <span>
            <?php if ($hours !== []): ?>
              <span class="font-semibold"><?= e(t('Horari')) ?></span>
              <?php foreach ($hours as $line): ?><span class="block"><?= e($line) ?></span><?php endforeach; ?>
            <?php else: ?>
              <?= e(t('Horari no indicat: consulteu-lo abans d\'anar-hi.')) ?>
            <?php endif; ?>
          </span>
        </li>
      </ul>
      <div class="mt-4 flex flex-wrap gap-2">
        <?php if (!empty($a['url'])): ?>
          <a href="<?= e($a['url']) ?>" class="btn-primary text-sm" rel="noopener noreferrer" target="_blank"><?= icon('external-link', 'size-4') ?><?= e(t('Web del lloc')) ?><span class="sr-only"> <?= e(t('(s\'obre en una pestanya nova)')) ?></span></a>
        <?php endif; ?>
        <a href="<?= e($directions) ?>" class="btn-ghost text-sm" rel="noopener noreferrer" target="_blank"><?= icon('route-2', 'size-4') ?><?= e(t('Com arribar-hi')) ?><span class="sr-only"> <?= e(t('(s\'obre en una pestanya nova)')) ?></span></a>
        <a href="/mapa?<?= e(http_build_query(['activitat' => $id])) ?>" class="btn-ghost text-sm"><?= icon('map-2', 'size-4') ?><?= e(t('Mostrar al mapa')) ?></a>
      </div>
    </section>

    <section class="panel" aria-labelledby="agenda-activitat">
      <h2 id="agenda-activitat" class="text-xl"><?= e(t('Agenda')) ?></h2>
      <?php if ($plans === []): ?>
        <p class="mt-2 text-sm text-ink-soft"><?= e(t('Encara no l\'heu agendada.')) ?></p>
      <?php else: ?>
        <ul class="mt-3 space-y-2">
          <?php foreach ($plans as $p): ?>
            <li class="flex items-center justify-between gap-2 text-sm">
              <span><span class="font-semibold"><?= e(format_date((string) $p['planned_on'])) ?></span><?= $p['starts_at'] !== null ? ' · ' . e(substr((string) $p['starts_at'], 0, 5)) : '' ?><?php if (!empty($p['note'])): ?><span class="block text-ink-soft"><?= e($p['note']) ?></span><?php endif; ?></span>
              <form method="post" action="/activitats/agenda/<?= e($p['id']) ?>/esborra">
                <?= csrf_field() ?>
                <input type="hidden" name="back" value="<?= e($self) ?>">
                <button type="submit" class="btn-ghost w-11 px-0" aria-label="<?= e(t('Treu de l\'agenda el :date', ['date' => format_date((string) $p['planned_on'])])) ?>"><?= icon('trash', 'size-4') ?></button>
              </form>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <div class="mt-3">
        <?= $view->partial('activities._plan-form', ['action' => $self . '/agenda', 'back' => $self, 'name' => (string) $a['name'], 'today' => $today, 'idPrefix' => 'agenda-fitxa']) ?>
      </div>
    </section>

    <section class="panel" aria-label="<?= e(t('Preferida i amagar')) ?>">
      <div class="flex flex-wrap gap-2">
        <form method="post" action="<?= e($self) ?>/preferida">
          <?= csrf_field() ?>
          <input type="hidden" name="back" value="<?= e($self) ?>">
          <button type="submit" class="btn-ghost text-sm<?= $flag['is_favorite'] ? ' border-accent-btn text-accent-ink' : '' ?>" aria-pressed="<?= $flag['is_favorite'] ? 'true' : 'false' ?>"><?= icon($flag['is_favorite'] ? 'heart-filled' : 'heart', 'size-4') ?><?= e(t('Preferida')) ?></button>
        </form>
        <form method="post" action="<?= e($self) ?>/<?= $flag['is_hidden'] ? 'mostra' : 'amaga' ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="back" value="<?= e($self) ?>">
          <button type="submit" class="btn-ghost text-sm"><?= icon($flag['is_hidden'] ? 'eye' : 'eye-off', 'size-4') ?><?= e($flag['is_hidden'] ? t('Torna a mostrar') : t('Amaga')) ?></button>
        </form>
      </div>
    </section>

    <p class="text-xs text-ink-soft"><?= th('Dades: © :osm (ODbL)', ['osm' => '<a href="' . e($osmUrl ?? 'https://www.openstreetmap.org/copyright') . '" rel="noopener noreferrer">' . e(t('col·laboradors d\'OpenStreetMap')) . '</a>']) ?><?= !empty($a['wikidata']) ? ' · ' . th(':link (CC0)', ['link' => '<a href="https://www.wikidata.org/wiki/' . e($a['wikidata']) . '" rel="noopener noreferrer">Wikidata</a>']) : '' ?><?= ($details['municipality_source'] ?? null) === 'nominatim' ? ' · ' . e(t('Població: Nominatim')) : '' ?></p>
  </aside>
</article>
