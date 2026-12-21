<?php
/** @var \App\Core\View $view */
/** @var array<string, array<string, mixed>> $zones */
/** @var array<string, mixed> $zone */
/** @var string $regionName Comunitat autònoma de la família */
/** @var int $total */
/** @var int $page */
/** @var int $pages */
/** @var bool $loading */
/** @var array{age: int|null, kind: string|null, favorites: bool, hidden: bool} $filters */
/** @var list<array<string, mixed>> $items */
/** @var int $hiddenCount */
/** @var string|null $notice */
/** @var list<int> $ages */
/** @var array<string, string> $subtypes */
/** @var array<string, string> $kinds */
/** @var array<string, string|int> $query */
$view->extends('layouts.app', ['title' => t('Activitats')]);
$back = '/activitats?' . http_build_query($query);
$groupLabels = ['comunitat' => $regionName, 'casa' => t('Casa'), 'destins' => t('Destins proposats')];
$zoneOptions = [];
foreach ($zones as $z) {
    $zoneOptions[$groupLabels[$z['group']]][$z['key']] = $z['label'];
}
$effortLabels = ['low' => t('Esforç baix'), 'medium' => t('Esforç mitjà'), 'high' => t('Esforç alt')];
$km = static fn (float $m): string => number_format($m / 1000, $m < 10000 ? 1 : 0, ',', '.');
$distance = $zone['from_home']
    ? static fn (float $m): string => $m < 1000 ? t('A menys d\'1 km de casa') : t('A :km km de casa', ['km' => $km($m)])
    : static fn (float $m): string => $m < 1000 ? t('A menys d\'1 km') : t('A :km km', ['km' => $km($m)]);
$pageUrl = static fn (int $p): string => '/activitats?' . http_build_query($query + ($p > 1 ? ['pagina' => $p] : []));
$ageRange = static function (array $a): string {
    $min = (int) $a['min_age'];
    $max = (int) $a['max_age'];
    if ($min === 0 && $max >= 99) {
        return t('Totes les edats');
    }
    return $max >= 99 ? t('A partir de :n anys', ['n' => $min]) : t('De :min a :max anys', ['min' => $min, 'max' => $max]);
};
$hasOsm = false;
?>
<p class="kicker"><?= e(t('Activitats')) ?></p>
<h1 class="mt-2 text-4xl"><?= th('Activitats per als :em', ['em' => '<em>' . e(t('petits')) . '</em>']) ?></h1>
<p class="mt-2 max-w-2xl text-ink-soft"><?= e(t('Llocs de :region, a prop de casa i dels destins proposats, adequats a les edats de la família. Les que amagueu no sortiran a les propostes; les preferides hi passen al davant.', ['region' => $regionName])) ?></p>

<p class="mt-4"><a href="/mapa?<?= e(http_build_query(['tipus' => 'activitats'] + (isset($zone['regions']) && count($zone['regions']) === 1 ? ['zona' => $zone['key']] : []))) ?>" class="btn-ghost"><?= icon('map-pin', 'size-4') ?><?= e(t('Veure les activitats en un mapa')) ?></a></p>

<form method="get" action="/activitats" class="panel mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4 lg:items-end" aria-label="<?= e(t('Filtres d\'activitats')) ?>">
  <?= $view->partial('components.select', ['name' => 'zona', 'label' => t('Zona'), 'options' => $zoneOptions, 'value' => $zone['key']]) ?>
  <?php
    $ageOptions = [];
    foreach ($ages as $a) {
        $ageOptions[$a] = tn(':n any', ':n anys', $a);
    }
    foreach (range(0, 17) as $a) {
        $ageOptions[$a] ??= tn(':n any', ':n anys', $a);
    }
  ?>
  <?= $view->partial('components.select', ['name' => 'edat', 'label' => t('Edat'), 'options' => $ageOptions, 'value' => $filters['age'], 'empty' => t('Totes les edats')]) ?>
  <?= $view->partial('components.select', ['name' => 'tipus', 'label' => t('Tipus'), 'options' => $kinds, 'value' => $filters['kind'], 'empty' => t('Tots els tipus')]) ?>
  <fieldset class="fieldset grid">
    <legend class="sr-only"><?= e(t('Opcions')) ?></legend>
    <label class="check"><input type="checkbox" name="preferides" value="1" <?= $filters['favorites'] ? 'checked' : '' ?>> <?= e(t('Només preferides')) ?></label>
    <label class="check"><input type="checkbox" name="amagades" value="1" <?= $filters['hidden'] ? 'checked' : '' ?>> <?= e(t('Mostra les amagades')) ?><?= $hiddenCount > 0 ? ' (' . e($hiddenCount) . ')' : '' ?></label>
  </fieldset>
  <div class="sm:col-span-2 lg:col-span-4">
    <button type="submit" class="btn-primary"><?= icon('adjustments-horizontal', 'size-4') ?><?= e(t('Aplica els filtres')) ?></button>
  </div>
</form>

<?php if ($notice !== null): ?>
  <p class="panel mt-6 flex items-start gap-3" role="status"><span class="text-accent-ink"><?= icon($loading ? 'info-circle' : 'alert-triangle') ?></span><?= e($notice) ?></p>
<?php endif; ?>

<section class="mt-8" aria-labelledby="llista-activitats">
  <h2 id="llista-activitats" class="text-xl"><?= e($zone['label']) ?> <span class="text-base font-normal text-ink-soft">· <?= e(tn(':n activitat', ':n activitats', $total)) ?></span></h2>
  <?php if ($zone['from_home']): ?><p class="mt-1 text-sm text-ink-soft"><?= e(t('Ordenades per distància des de casa.')) ?></p><?php endif; ?>
  <?php if ($items === []): ?>
    <p class="panel mt-4"><?= e(t('No hi ha activitats que encaixin amb aquests filtres.')) ?></p>
  <?php else: ?>
    <ul class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
      <?php foreach ($items as $a): ?>
        <?php $hasOsm = $hasOsm || !$a['own']; ?>
        <li class="card card-activity flex flex-col p-5 pt-6<?= $a['is_hidden'] ? ' opacity-70' : '' ?>">
          <p class="kicker">
            <?= e($a['own'] ? t('Pròpia') : ($subtypes[$a['subtype']] ?? $kinds[$a['kind']] ?? t('Activitat'))) ?>
            <?php if (!$a['own'] && $a['is_favorite']): ?> · <?= e(t('Preferida')) ?><?php endif; ?>
            <?php if ($a['is_hidden']): ?> · <?= e(t('Amagada')) ?><?php endif; ?>
          </p>
          <h3 class="mt-1 text-lg"><?= e($a['name']) ?></h3>
          <ul class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm text-ink-soft">
            <li class="flex items-center gap-1"><?= icon('map-pin', 'size-4') ?><?= e($distance((float) $a['distance_m'])) ?></li>
            <li class="flex items-center gap-1"><?= icon('users-group', 'size-4') ?><?= e($ageRange($a)) ?></li>
            <?php if (!empty($a['effort'])): ?><li class="flex items-center gap-1"><?= icon('walk', 'size-4') ?><?= e($effortLabels[$a['effort']] ?? '') ?></li><?php endif; ?>
            <?php if (!empty($a['duration_min'])): ?><li class="flex items-center gap-1"><?= icon('clock', 'size-4') ?><?= e(\App\Services\Engine\ProposalPresenter::minutes((int) $a['duration_min'])) ?></li><?php endif; ?>
            <?php if ($a['is_free'] !== null): ?><li><?= e((int) $a['is_free'] === 1 ? t('Gratuïta') : t('Pot ser de pagament')) ?></li><?php endif; ?>
          </ul>
          <?php if ($a['own'] && !empty($a['note'])): ?><p class="mt-2 text-sm"><?= e($a['note']) ?></p><?php endif; ?>
          <div class="mt-auto flex flex-wrap items-center gap-2 pt-4">
            <?php if (!empty($a['url'])): ?>
              <a href="<?= e($a['url']) ?>" class="btn-ghost text-sm" rel="noopener noreferrer" target="_blank"><?= icon('external-link', 'size-4') ?><?= e(t('Web')) ?><span class="sr-only"> <?= e(t('de :name (s\'obre en una pestanya nova)', ['name' => $a['name']])) ?></span></a>
            <?php endif; ?>
            <?php if ($a['own']): ?>
              <form method="post" action="/activitats/propies/<?= e($a['id']) ?>/esborra" class="ml-auto">
                <?= csrf_field() ?>
                <input type="hidden" name="back" value="<?= e($back) ?>">
                <button type="submit" class="btn-ghost text-sm"><?= icon('trash', 'size-4') ?><?= e(t('Esborra')) ?><span class="sr-only"> <?= e($a['name']) ?></span></button>
              </form>
            <?php else: ?>
              <div class="ml-auto flex gap-1">
                <form method="post" action="/activitats/<?= e($a['id']) ?>/preferida">
                  <?= csrf_field() ?>
                  <input type="hidden" name="back" value="<?= e($back) ?>">
                  <button type="submit" class="btn-ghost w-11 px-0<?= $a['is_favorite'] ? ' border-accent-btn text-accent-ink' : '' ?>" aria-pressed="<?= $a['is_favorite'] ? 'true' : 'false' ?>"
                    aria-label="<?= e(t('Preferida: :name', ['name' => $a['name']])) ?>"><?= icon($a['is_favorite'] ? 'heart-filled' : 'heart', 'size-5') ?></button>
                </form>
                <form method="post" action="/activitats/<?= e($a['id']) ?>/<?= $a['is_hidden'] ? 'mostra' : 'amaga' ?>">
                  <?= csrf_field() ?>
                  <input type="hidden" name="back" value="<?= e($back) ?>">
                  <button type="submit" class="btn-ghost w-11 px-0" aria-label="<?= e($a['is_hidden'] ? t('Torna a mostrar: :name', ['name' => $a['name']]) : t('Amaga: :name', ['name' => $a['name']])) ?>"><?= icon($a['is_hidden'] ? 'eye' : 'eye-off', 'size-5') ?></button>
                </form>
              </div>
            <?php endif; ?>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if ($pages > 1): ?>
      <nav class="mt-6 flex flex-wrap items-center gap-3" aria-label="<?= e(t('Pàgines d\'activitats')) ?>">
        <?php if ($page > 1): ?><a class="btn-ghost" href="<?= e($pageUrl($page - 1)) ?>"><?= e(t('Anteriors')) ?></a><?php endif; ?>
        <span class="text-sm text-ink-soft"><?= e(t('Pàgina :n de :total', ['n' => $page, 'total' => $pages])) ?></span>
        <?php if ($page < $pages): ?><a class="btn-ghost" href="<?= e($pageUrl($page + 1)) ?>"><?= e(t('Següents')) ?></a><?php endif; ?>
      </nav>
    <?php endif; ?>
    <?php if ($hasOsm): ?>
      <p class="mt-4 text-xs text-ink-soft"><?= th('Dades de llocs: © :osm (ODbL). Comproveu horaris i preus a la web de cada lloc.', ['osm' => '<a href="https://www.openstreetmap.org/copyright" rel="noopener noreferrer">' . e(t('col·laboradors d\'OpenStreetMap')) . '</a>']) ?></p>
    <?php endif; ?>
  <?php endif; ?>
</section>

<section class="panel mt-10" aria-labelledby="nova-activitat">
  <h2 id="nova-activitat" class="text-xl"><?= e(t('Afegeix una activitat pròpia')) ?></h2>
  <p class="mt-1 text-sm text-ink-soft"><?= e(t('Un lloc que us agrada i que no surt a la llista. Només el veurà la vostra família.')) ?></p>
  <form method="post" action="/activitats" class="mt-4 grid gap-4 sm:grid-cols-2">
    <?= csrf_field() ?>
    <input type="hidden" name="back" value="<?= e($back) ?>">
    <?= $view->partial('components.field', ['name' => 'name', 'label' => t('Nom'), 'required' => true]) ?>
    <?= $view->partial('components.select', ['name' => 'zone', 'label' => t('Zona'), 'options' => $zoneOptions, 'value' => old('zone', $zone['key']), 'required' => true]) ?>
    <?= $view->partial('components.select', ['name' => 'kind', 'label' => t('Tipus'), 'options' => $kinds, 'value' => old('kind', 'cultural'), 'required' => true]) ?>
    <div class="grid grid-cols-2 gap-4">
      <?= $view->partial('components.field', ['name' => 'min_age', 'label' => t('Edat mínima'), 'type' => 'number']) ?>
      <?= $view->partial('components.field', ['name' => 'max_age', 'label' => t('Edat màxima'), 'type' => 'number']) ?>
    </div>
    <?= $view->partial('components.field', ['name' => 'url', 'label' => t('Enllaç (opcional)'), 'type' => 'url']) ?>
    <?= $view->partial('components.field', ['name' => 'note', 'label' => t('Nota (opcional)'), 'help' => t('Per exemple: «millor al matí».')]) ?>
    <div class="sm:col-span-2">
      <button type="submit" class="btn-primary"><?= icon('plus', 'size-4') ?><?= e(t('Afegeix l\'activitat')) ?></button>
    </div>
  </form>
</section>
