<?php
/**
 * Targeta d'una activitat (catàleg o pròpia): foto, tipus, nom, població i distància, resum i accions
 * (fitxa, mapa, agendar, preferida i amagar).
 *
 * @var \App\Core\View $view
 * @var array<string, mixed> $a
 * @var string $back
 * @var string $today
 * @var callable(float): string $distance
 * @var callable(array<string, mixed>): string $ageRange
 * @var array<string, string> $subtypes
 * @var array<string, string> $kinds
 */
$own = (bool) $a['own'];
$subtypeIcons = ['museum' => 'building-community', 'castle' => 'building-castle', 'beach' => 'beach', 'zoo' => 'paw', 'aquarium' => 'paw',
    'park' => 'trees', 'nature_reserve' => 'trees', 'viewpoint' => 'mountain', 'playground' => 'baby-carriage', 'water_park' => 'swimming',
    'theme_park' => 'ticket', 'attraction' => 'map-pin'];
$kicker = $own ? t('Pròpia') : ($subtypes[$a['subtype']] ?? $kinds[$a['kind']] ?? t('Activitat'));
$detailUrl = $own ? null : '/activitats/' . (int) $a['id'];
$mapUrl = '/mapa?' . http_build_query($own ? ['propia' => (int) $a['id']] : ['activitat' => (int) $a['id']]);
$place = trim((string) ($a['place_name'] ?? ''));
$photo = $a['photo'] ?? null;
$effortLabels = ['low' => t('Esforç baix'), 'medium' => t('Esforç mitjà'), 'high' => t('Esforç alt')];
?>
<li class="card card-activity relative flex flex-col<?= $a['is_hidden'] ? ' opacity-70' : '' ?>">
  <?php if ($photo !== null): ?>
    <figure class="activity-photo">
      <?php if ($detailUrl !== null): ?><a href="<?= e($detailUrl) ?>" class="photo-link" tabindex="-1" aria-hidden="true"></a><?php endif; ?>
      <img src="<?= e($photo['url']) ?>" alt="" loading="lazy" decoding="async">
      <?= $view->partial('activities._photo-credit', ['photo' => $photo]) ?>
    </figure>
  <?php elseif (!$own): ?>
    <div class="activity-photo is-empty" aria-hidden="true"><a href="<?= e($detailUrl) ?>" class="photo-link" tabindex="-1" aria-hidden="true"></a><?= icon($subtypeIcons[$a['subtype']] ?? 'map-pin', 'size-10') ?></div>
  <?php endif; ?>
<?php if (!$own): ?>
    <div class="activity-flags">
      <form method="post" action="/activitats/<?= e($a['id']) ?>/preferida">
        <?= csrf_field() ?>
        <input type="hidden" name="back" value="<?= e($back) ?>">
        <button type="submit" class="icon-chip<?= $a['is_favorite'] ? ' is-on' : '' ?>" aria-pressed="<?= $a['is_favorite'] ? 'true' : 'false' ?>"
          aria-label="<?= e(t('Preferida: :name', ['name' => $a['name']])) ?>"><?= icon($a['is_favorite'] ? 'heart-filled' : 'heart', 'size-5') ?></button>
      </form>
      <form method="post" action="/activitats/<?= e($a['id']) ?>/<?= $a['is_hidden'] ? 'mostra' : 'amaga' ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="back" value="<?= e($back) ?>">
        <button type="submit" class="icon-chip" aria-label="<?= e($a['is_hidden'] ? t('Torna a mostrar: :name', ['name' => $a['name']]) : t('Amaga: :name', ['name' => $a['name']])) ?>"><?= icon($a['is_hidden'] ? 'eye' : 'eye-off', 'size-5') ?></button>
      </form>
    </div>
  <?php endif; ?>
  <div class="flex flex-1 flex-col p-5<?= $own ? ' pt-6' : '' ?>">
    <p class="kicker">
      <?= e($kicker) ?>
      <?php if (!$own && $a['is_favorite']): ?> · <?= e(t('Preferida')) ?><?php endif; ?>
      <?php if ($a['is_hidden']): ?> · <?= e(t('Amagada')) ?><?php endif; ?>
    </p>
    <h3 class="mt-1 text-lg">
      <?php if ($detailUrl !== null): ?><a href="<?= e($detailUrl) ?>" class="no-underline hover:underline"><?= e($a['name']) ?></a><?php else: ?><?= e($a['name']) ?><?php endif; ?>
    </h3>
    <p class="mt-1 flex flex-wrap items-center gap-x-1 text-sm text-ink-soft">
      <?= icon('map-pin', 'size-4') ?>
      <?php if ($place !== ''): ?><span class="font-semibold text-ink"><?= e($place) ?></span><span aria-hidden="true">·</span><?php endif; ?>
      <span><?= e($distance((float) $a['distance_m'])) ?></span>
    </p>
    <?php if (($a['summary'] ?? '') !== ''): ?>
      <p class="mt-2 line-clamp-3 text-sm"><?= e($a['summary']) ?></p>
    <?php endif; ?>
    <ul class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm text-ink-soft">
      <li class="flex items-center gap-1"><?= icon('users-group', 'size-4') ?><?= e($ageRange($a)) ?></li>
      <?php if (!empty($a['effort'])): ?><li class="flex items-center gap-1"><?= icon('walk', 'size-4') ?><?= e($effortLabels[$a['effort']] ?? '') ?></li><?php endif; ?>
      <?php if ($a['is_free'] !== null && (int) $a['is_free'] === 1): ?><li class="flex items-center gap-1"><?= icon('coin-euro', 'size-4') ?><?= e(t('Gratuïta')) ?></li><?php endif; ?>
    </ul>
    <?php if (!empty($a['planned_on'])): ?>
      <p class="mt-3 flex items-center gap-2 text-sm font-semibold text-accent-ink"><?= icon('calendar-event', 'size-4') ?><?= e(t('Agendada: :date', ['date' => format_date((string) $a['planned_on'])])) ?></p>
    <?php endif; ?>
    <div class="mt-auto pt-4">
      <div class="flex flex-wrap items-center gap-2">
        <?php if ($detailUrl !== null): ?>
          <a href="<?= e($detailUrl) ?>" class="btn-primary text-sm"><?= e(t('Detall')) ?><span class="sr-only"> <?= e($a['name']) ?></span></a>
        <?php endif; ?>
        <a href="<?= e($mapUrl) ?>" class="btn-ghost text-sm"><?= icon('map-2', 'size-4') ?><?= e(t('Mostrar al mapa')) ?><span class="sr-only"> <?= e($a['name']) ?></span></a>
        <?php if ($own): ?>
          <?php if (!empty($a['url'])): ?>
            <a href="<?= e($a['url']) ?>" class="btn-ghost text-sm" rel="noopener noreferrer" target="_blank"><?= icon('external-link', 'size-4') ?><?= e(t('Web')) ?><span class="sr-only"> <?= e(t('de :name (s\'obre en una pestanya nova)', ['name' => $a['name']])) ?></span></a>
          <?php endif; ?>
        <?php endif; ?>
        <?= $view->partial('activities._plan-form', [
            'action' => $own ? '/activitats/propies/' . (int) $a['id'] . '/agenda' : '/activitats/' . (int) $a['id'] . '/agenda',
            'back' => $back, 'name' => (string) $a['name'], 'today' => $today,
            'idPrefix' => 'agenda-' . ($own ? 'p' : 'a') . (int) $a['id'],
        ]) ?>
        <?php if ($own): ?>
          <form method="post" action="/activitats/propies/<?= e($a['id']) ?>/esborra" class="ml-auto">
            <?= csrf_field() ?>
            <input type="hidden" name="back" value="<?= e($back) ?>">
            <button type="submit" class="btn-ghost w-11 px-0" aria-label="<?= e(t('Esborra: :name', ['name' => $a['name']])) ?>"><?= icon('trash', 'size-5') ?></button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</li>
