<?php
/** @var \App\Core\View $view */
/** @var array<string, array{key: string, label: string, lat: float, lon: float}> $zones */
/** @var array{key: string, label: string, lat: float, lon: float} $zone */
/** @var array{age: int|null, kind: string|null, favorites: bool, hidden: bool} $filters */
/** @var list<array<string, mixed>> $items */
/** @var int $hiddenCount */
/** @var string|null $notice */
/** @var list<int> $ages */
/** @var array<string, string> $subtypes */
/** @var array<string, string> $kinds */
/** @var array<string, string|int> $query */
$view->extends('layouts.app', ['title' => 'Activitats']);
$back = '/activitats?' . http_build_query($query);
$zoneOptions = array_map(static fn (array $z): string => $z['label'], $zones);
$effortLabels = ['low' => 'Esforç baix', 'medium' => 'Esforç mitjà', 'high' => 'Esforç alt'];
$distance = static fn (float $m): string => $m < 1000 ? 'A menys d\'1 km' : 'A ' . number_format($m / 1000, $m < 10000 ? 1 : 0, ',', '.') . ' km';
$ageRange = static function (array $a): string {
    $min = (int) $a['min_age'];
    $max = (int) $a['max_age'];
    if ($min === 0 && $max >= 99) {
        return 'Totes les edats';
    }
    return $max >= 99 ? "A partir de {$min} anys" : "De {$min} a {$max} anys";
};
$hasOsm = false;
?>
<p class="kicker">Activitats</p>
<h1 class="mt-2 text-4xl">Activitats per als <em>petits</em></h1>
<p class="mt-2 max-w-2xl text-ink-soft">Llocs a prop de casa i dels destins proposats, adequats a les edats de la família. Les que amagueu no sortiran a les propostes; les preferides hi passen al davant.</p>

<form method="get" action="/activitats" class="panel mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4 lg:items-end" aria-label="Filtres d'activitats">
  <?= $view->partial('components.select', ['name' => 'zona', 'label' => 'Zona', 'options' => $zoneOptions, 'value' => $zone['key']]) ?>
  <?php
    $ageOptions = [];
    foreach ($ages as $a) {
        $ageOptions[$a] = $a === 1 ? '1 any' : "{$a} anys";
    }
    foreach (range(0, 17) as $a) {
        $ageOptions[$a] ??= $a === 1 ? '1 any' : "{$a} anys";
    }
  ?>
  <?= $view->partial('components.select', ['name' => 'edat', 'label' => 'Edat', 'options' => $ageOptions, 'value' => $filters['age'], 'empty' => 'Totes les edats']) ?>
  <?= $view->partial('components.select', ['name' => 'tipus', 'label' => 'Tipus', 'options' => $kinds, 'value' => $filters['kind'], 'empty' => 'Tots els tipus']) ?>
  <fieldset class="fieldset grid">
    <legend class="sr-only">Opcions</legend>
    <label class="check"><input type="checkbox" name="preferides" value="1" <?= $filters['favorites'] ? 'checked' : '' ?>> Només preferides</label>
    <label class="check"><input type="checkbox" name="amagades" value="1" <?= $filters['hidden'] ? 'checked' : '' ?>> Mostra les amagades<?= $hiddenCount > 0 ? ' (' . e($hiddenCount) . ')' : '' ?></label>
  </fieldset>
  <div class="sm:col-span-2 lg:col-span-4">
    <button type="submit" class="btn-primary"><?= icon('adjustments-horizontal', 'size-4') ?>Aplica els filtres</button>
  </div>
</form>

<?php if ($notice !== null): ?>
  <p class="panel mt-6 flex items-start gap-3" role="status"><span class="text-accent-ink"><?= icon('alert-triangle') ?></span><?= e($notice) ?></p>
<?php endif; ?>

<section class="mt-8" aria-labelledby="llista-activitats">
  <h2 id="llista-activitats" class="text-xl"><?= e($zone['label']) ?> <span class="text-base font-normal text-ink-soft">· <?= e(count($items)) ?> <?= count($items) === 1 ? 'activitat' : 'activitats' ?></span></h2>
  <?php if ($items === []): ?>
    <p class="panel mt-4">No hi ha activitats que encaixin amb aquests filtres.</p>
  <?php else: ?>
    <ul class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
      <?php foreach ($items as $a): ?>
        <?php $hasOsm = $hasOsm || !$a['own']; ?>
        <li class="card card-activity flex flex-col p-5 pt-6<?= $a['is_hidden'] ? ' opacity-70' : '' ?>">
          <p class="kicker">
            <?= e($a['own'] ? 'Pròpia' : ($subtypes[$a['subtype']] ?? $kinds[$a['kind']] ?? 'Activitat')) ?>
            <?php if (!$a['own'] && $a['is_favorite']): ?> · Preferida<?php endif; ?>
            <?php if ($a['is_hidden']): ?> · Amagada<?php endif; ?>
          </p>
          <h3 class="mt-1 text-lg"><?= e($a['name']) ?></h3>
          <ul class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm text-ink-soft">
            <li class="flex items-center gap-1"><?= icon('map-pin', 'size-4') ?><?= e($distance((float) $a['distance_m'])) ?></li>
            <li class="flex items-center gap-1"><?= icon('users-group', 'size-4') ?><?= e($ageRange($a)) ?></li>
            <?php if (!empty($a['effort'])): ?><li class="flex items-center gap-1"><?= icon('walk', 'size-4') ?><?= e($effortLabels[$a['effort']] ?? '') ?></li><?php endif; ?>
            <?php if (!empty($a['duration_min'])): ?><li class="flex items-center gap-1"><?= icon('clock', 'size-4') ?><?= e(\App\Services\Engine\ProposalPresenter::minutes((int) $a['duration_min'])) ?></li><?php endif; ?>
            <?php if ($a['is_free'] !== null): ?><li><?= (int) $a['is_free'] === 1 ? 'Gratuïta' : 'Pot ser de pagament' ?></li><?php endif; ?>
          </ul>
          <?php if ($a['own'] && !empty($a['note'])): ?><p class="mt-2 text-sm"><?= e($a['note']) ?></p><?php endif; ?>
          <div class="mt-auto flex flex-wrap items-center gap-2 pt-4">
            <?php if (!empty($a['url'])): ?>
              <a href="<?= e($a['url']) ?>" class="btn-ghost text-sm" rel="noopener noreferrer" target="_blank"><?= icon('external-link', 'size-4') ?>Web<span class="sr-only"> de <?= e($a['name']) ?> (s'obre en una pestanya nova)</span></a>
            <?php endif; ?>
            <?php if ($a['own']): ?>
              <form method="post" action="/activitats/propies/<?= e($a['id']) ?>/esborra" class="ml-auto">
                <?= csrf_field() ?>
                <input type="hidden" name="back" value="<?= e($back) ?>">
                <button type="submit" class="btn-ghost text-sm"><?= icon('trash', 'size-4') ?>Esborra<span class="sr-only"> <?= e($a['name']) ?></span></button>
              </form>
            <?php else: ?>
              <div class="ml-auto flex gap-1">
                <form method="post" action="/activitats/<?= e($a['id']) ?>/preferida">
                  <?= csrf_field() ?>
                  <input type="hidden" name="back" value="<?= e($back) ?>">
                  <button type="submit" class="btn-ghost w-11 px-0<?= $a['is_favorite'] ? ' border-accent-btn text-accent-ink' : '' ?>" aria-pressed="<?= $a['is_favorite'] ? 'true' : 'false' ?>"
                    aria-label="<?= e('Preferida: ' . $a['name']) ?>"><?= icon($a['is_favorite'] ? 'heart-filled' : 'heart', 'size-5') ?></button>
                </form>
                <form method="post" action="/activitats/<?= e($a['id']) ?>/<?= $a['is_hidden'] ? 'mostra' : 'amaga' ?>">
                  <?= csrf_field() ?>
                  <input type="hidden" name="back" value="<?= e($back) ?>">
                  <button type="submit" class="btn-ghost w-11 px-0" aria-label="<?= e(($a['is_hidden'] ? 'Torna a mostrar: ' : 'Amaga: ') . $a['name']) ?>"><?= icon($a['is_hidden'] ? 'eye' : 'eye-off', 'size-5') ?></button>
                </form>
              </div>
            <?php endif; ?>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if ($hasOsm): ?>
      <p class="mt-4 text-xs text-ink-soft">Dades de llocs: © <a href="https://www.openstreetmap.org/copyright" rel="noopener noreferrer">col·laboradors d'OpenStreetMap</a> (ODbL). Comproveu horaris i preus a la web de cada lloc.</p>
    <?php endif; ?>
  <?php endif; ?>
</section>

<section class="panel mt-10" aria-labelledby="nova-activitat">
  <h2 id="nova-activitat" class="text-xl">Afegeix una activitat pròpia</h2>
  <p class="mt-1 text-sm text-ink-soft">Un lloc que us agrada i que no surt a la llista. Només el veurà la vostra família.</p>
  <form method="post" action="/activitats" class="mt-4 grid gap-4 sm:grid-cols-2">
    <?= csrf_field() ?>
    <input type="hidden" name="back" value="<?= e($back) ?>">
    <?= $view->partial('components.field', ['name' => 'name', 'label' => 'Nom', 'required' => true]) ?>
    <?= $view->partial('components.select', ['name' => 'zone', 'label' => 'Zona', 'options' => $zoneOptions, 'value' => old('zone', $zone['key']), 'required' => true]) ?>
    <?= $view->partial('components.select', ['name' => 'kind', 'label' => 'Tipus', 'options' => $kinds, 'value' => old('kind', 'cultural'), 'required' => true]) ?>
    <div class="grid grid-cols-2 gap-4">
      <?= $view->partial('components.field', ['name' => 'min_age', 'label' => 'Edat mínima', 'type' => 'number']) ?>
      <?= $view->partial('components.field', ['name' => 'max_age', 'label' => 'Edat màxima', 'type' => 'number']) ?>
    </div>
    <?= $view->partial('components.field', ['name' => 'url', 'label' => 'Enllaç (opcional)', 'type' => 'url']) ?>
    <?= $view->partial('components.field', ['name' => 'note', 'label' => 'Nota (opcional)', 'help' => 'Per exemple: «millor al matí».']) ?>
    <div class="sm:col-span-2">
      <button type="submit" class="btn-primary"><?= icon('plus', 'size-4') ?>Afegeix l'activitat</button>
    </div>
  </form>
</section>
