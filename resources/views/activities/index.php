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
/** @var array<string, int> $places Poblacions de la zona => nombre d'activitats */
/** @var int $bare Llocs d'interès sense dades amagats darrere de «Mostra'n més» */
/** @var bool $enriching */
/** @var string $today */
$view->extends('layouts.app', ['title' => t('Activitats')]);
$back = '/activitats?' . http_build_query($query);
$groupLabels = ['comunitat' => $regionName, 'casa' => t('Casa'), 'destins' => t('Destins proposats')];
$zoneOptions = [];
foreach ($zones as $z) {
    $zoneOptions[$groupLabels[$z['group']]][$z['key']] = $z['label'];
}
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

<form method="get" action="/activitats" class="panel mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-5 lg:items-end" aria-label="<?= e(t('Filtres d\'activitats')) ?>">
  <?= $view->partial('components.select', ['name' => 'zona', 'label' => t('Zona'), 'options' => $zoneOptions, 'value' => $zone['key']]) ?>
  <?php
    $placeOptions = [];
    foreach ($places as $placeName => $n) {
        $placeOptions[$placeName] = $placeName . ' (' . $n . ')';
    }
  ?>
  <?= $view->partial('components.select', ['name' => 'poblacio', 'label' => t('Població'), 'options' => $placeOptions, 'value' => $filters['place'], 'empty' => t('Totes les poblacions')]) ?>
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
  <div class="sm:col-span-2 lg:col-span-5">
    <button type="submit" class="btn-primary"><?= icon('adjustments-horizontal', 'size-4') ?><?= e(t('Aplica els filtres')) ?></button>
  </div>
</form>

<?php if ($notice !== null): ?>
  <p class="panel mt-6 flex items-start gap-3" role="status"><span class="text-accent-ink"><?= icon($loading ? 'info-circle' : 'alert-triangle') ?></span><?= e($notice) ?></p>
<?php endif; ?>

<section class="mt-8" aria-labelledby="llista-activitats">
  <h2 id="llista-activitats" class="text-xl"><?= e($zone['label']) ?> <span class="text-base font-normal text-ink-soft">· <?= e(tn(':n activitat', ':n activitats', $total)) ?></span></h2>
  <p class="mt-1 text-sm text-ink-soft"><?= e($zone['from_home'] ? t('Primer les que tenen descripció o foto; dins de cada grup, per distància des de casa.') : t('Primer les que tenen descripció o foto; dins de cada grup, per distància.')) ?></p>
  <?php if ($enriching): ?>
    <p class="mt-2 flex items-center gap-2 text-sm text-ink-soft" role="status"><?= icon('info-circle', 'size-4') ?><?= e(t('Estem completant la població, la descripció i les fotos d\'aquestes activitats. Torneu-hi d\'aquí a uns minuts.')) ?></p>
  <?php endif; ?>
  <?php if ($items === []): ?>
    <p class="panel mt-4"><?= e(t('No hi ha activitats que encaixin amb aquests filtres.')) ?></p>
  <?php else: ?>
    <ul class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
      <?php foreach ($items as $a): ?>
        <?php $hasOsm = $hasOsm || !$a['own']; ?>
        <?= $view->partial('components.activity-card', ['a' => $a, 'back' => $back, 'today' => $today, 'distance' => $distance,
            'ageRange' => $ageRange, 'subtypes' => $subtypes, 'kinds' => $kinds]) ?>
      <?php endforeach; ?>
    </ul>
    <?php if ($bare > 0 && $page === $pages): ?>
      <p class="mt-6"><a class="btn-ghost whitespace-normal py-2 text-center" href="<?= e('/activitats?' . http_build_query($query + ['totes' => '1'])) ?>"><?= icon('plus', 'size-4') ?><?= e(tn('Mostra\'n :n més (lloc d\'interès sense descripció)', 'Mostra\'n :n més (llocs d\'interès sense descripció)', $bare)) ?></a></p>
    <?php endif; ?>
    <?php if ($pages > 1): ?>
      <nav class="mt-6 flex flex-wrap items-center gap-3" aria-label="<?= e(t('Pàgines d\'activitats')) ?>">
        <?php if ($page > 1): ?><a class="btn-ghost" href="<?= e($pageUrl($page - 1)) ?>"><?= e(t('Anteriors')) ?></a><?php endif; ?>
        <span class="text-sm text-ink-soft"><?= e(t('Pàgina :n de :total', ['n' => $page, 'total' => $pages])) ?></span>
        <?php if ($page < $pages): ?><a class="btn-ghost" href="<?= e($pageUrl($page + 1)) ?>"><?= e(t('Següents')) ?></a><?php endif; ?>
      </nav>
    <?php endif; ?>
    <?php if ($hasOsm): ?>
      <p class="mt-4 text-xs text-ink-soft"><?= th('Dades de llocs: © :osm (ODbL); descripcions de Wikidata i la Viquipèdia (CC BY-SA); fotos de Wikimedia Commons amb l\'autor indicat. Comproveu horaris i preus a la web de cada lloc.', ['osm' => '<a href="https://www.openstreetmap.org/copyright" rel="noopener noreferrer">' . e(t('col·laboradors d\'OpenStreetMap')) . '</a>']) ?></p>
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
