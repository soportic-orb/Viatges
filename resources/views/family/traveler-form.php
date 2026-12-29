<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed>|null $traveler */
/** @var array<int, string> $members */
/** @var array<int, int> $years */
/** @var array<string, string> $doc Dades de viatge desxifrades (0.18.0) */
$view->extends('layouts.app', ['title' => $traveler ? t('Edita el viatger') : t('Nou viatger')]);
$action = $traveler ? '/familia/viatgers/' . $traveler['id'] : '/familia/viatgers';
$kind = (string) old('kind', $traveler['kind'] ?? 'child');
$months = array_combine(range(1, 12), array_map(static fn (string $m): string => t($m), ['gener', 'febrer', 'març', 'abril', 'maig', 'juny', 'juliol', 'agost', 'setembre', 'octubre', 'novembre', 'desembre']));
?>
<a href="/familia" class="inline-flex min-h-11 items-center text-sm">&larr; <?= e(t('Torna a la família')) ?></a>
<h1 class="mt-2 text-4xl"><?= $traveler ? th('Edita :em', ['em' => '<em>' . e($traveler['display_name']) . '</em>']) : th('Nou :em', ['em' => '<em>' . e(t('viatger')) . '</em>']) ?></h1>
<form method="post" action="<?= e($action) ?>" class="mt-6 grid max-w-xl gap-5" novalidate x-data="kindSwitch" data-initial="<?= e($kind) ?>">
  <?= csrf_field() ?>
  <fieldset class="fieldset">
    <legend class="field-label"><?= e(t('Tipus')) ?></legend>
    <div class="flex flex-wrap gap-x-6">
      <div class="check"><input type="radio" id="kind-child" name="kind" value="child"<?= $kind === 'child' ? ' checked' : '' ?> x-on:change="setKind"><label for="kind-child"><?= e(t('Infant')) ?></label></div>
      <div class="check"><input type="radio" id="kind-adult" name="kind" value="adult"<?= $kind === 'adult' ? ' checked' : '' ?> x-on:change="setKind"><label for="kind-adult"><?= e(t('Adult')) ?></label></div>
    </div>
    <?php if ($err = field_error('kind')): ?><p class="field-error"><?= e($err) ?></p><?php endif; ?>
  </fieldset>

  <?= $view->partial('components.field', ['name' => 'display_name', 'label' => t('Nom o àlies'), 'required' => true, 'value' => old('display_name', $traveler['display_name'] ?? ''), 'help' => t('Només el veu la vostra família. Pot ser un àlies; mai s\'envia a cap servei extern.')]) ?>

  <div class="grid gap-4 sm:grid-cols-2" x-show="isChild">
    <?= $view->partial('components.select', ['name' => 'birth_month', 'label' => t('Mes de naixement'), 'options' => $months, 'empty' => t('Tria el mes'), 'value' => old('birth_month', $traveler['birth_month'] ?? '')]) ?>
    <?= $view->partial('components.select', ['name' => 'birth_year', 'label' => t('Any de naixement'), 'options' => $years, 'empty' => t('Tria l\'any'), 'value' => old('birth_year', $traveler['birth_year'] ?? '')]) ?>
    <p class="field-help sm:col-span-2"><?= e(t('Dels infants només desem el mes i l\'any de naixement, per calcular l\'edat a la data de cada viatge.')) ?></p>
  </div>

  <div x-show="isAdult">
    <?php if ($members !== []): ?>
      <?= $view->partial('components.select', ['name' => 'user_id', 'label' => t('Compte vinculat (opcional)'), 'options' => $members, 'empty' => t('Sense compte'), 'value' => old('user_id', $traveler['user_id'] ?? ''), 'help' => t('Vincula l\'adult amb un membre de la família que tingui compte.')]) ?>
    <?php else: ?>
      <p class="field-help"><?= e(t('No hi ha cap membre amb compte per vincular.')) ?></p>
    <?php endif; ?>
  </div>

  <?php
  $docField = static fn (string $f): string => (string) old("doc.{$f}", $doc[$f] ?? '');
  $docOpen = $doc !== [] || array_filter(array_map(static fn (string $f): ?string => field_error("doc.{$f}"), \App\Services\Booking\TravelDocuments::FIELDS)) !== [];
  ?>
  <details class="panel"<?= $docOpen ? ' open' : '' ?>>
    <summary class="flex min-h-11 cursor-pointer items-center gap-2 font-semibold"><?= icon('id', 'size-5') ?><?= e(t('Dades per reservar vols (opcional)')) ?></summary>
    <p class="field-help mt-2"><?= e(t('Les companyies demanen el nom complet, la data de naixement i el document de cada passatger. Es desen xifrades i només s\'envien a Nuitee quan reserveu un vol. També les podeu omplir en el moment de reservar.')) ?></p>
    <div class="mt-4 grid gap-4 sm:grid-cols-2">
      <?= $view->partial('components.field', ['name' => 'doc[first_name]', 'label' => t('Nom (com al document)'), 'value' => $docField('first_name'), 'autocomplete' => 'off']) ?>
      <?= $view->partial('components.field', ['name' => 'doc[last_name]', 'label' => t('Cognoms'), 'value' => $docField('last_name'), 'autocomplete' => 'off']) ?>
      <?= $view->partial('components.field', ['name' => 'doc[birth_date]', 'label' => t('Data de naixement'), 'type' => 'date', 'value' => $docField('birth_date')]) ?>
      <?= $view->partial('components.select', ['name' => 'doc[gender]', 'label' => t('Sexe (com al document)'), 'options' => ['F' => t('Dona'), 'M' => t('Home')], 'empty' => t('Tria'), 'value' => $docField('gender')]) ?>
      <?= $view->partial('components.field', ['name' => 'doc[nationality]', 'label' => t('Nacionalitat'), 'value' => $docField('nationality'), 'help' => t('Codi de país de 2 lletres (ES, FR…).')]) ?>
      <?= $view->partial('components.select', ['name' => 'doc[doc_type]', 'label' => t('Document'), 'options' => ['passport' => t('Passaport'), 'id_card' => t('DNI o document d\'identitat')], 'empty' => t('Tria'), 'value' => $docField('doc_type')]) ?>
      <?= $view->partial('components.field', ['name' => 'doc[doc_number]', 'label' => t('Número del document'), 'value' => $docField('doc_number'), 'autocomplete' => 'off']) ?>
      <?= $view->partial('components.field', ['name' => 'doc[doc_country]', 'label' => t('País d\'expedició'), 'value' => $docField('doc_country')]) ?>
      <?= $view->partial('components.field', ['name' => 'doc[doc_expiry]', 'label' => t('Data de caducitat'), 'type' => 'date', 'value' => $docField('doc_expiry')]) ?>
    </div>
  </details>

  <div class="flex flex-wrap gap-3">
    <button type="submit" class="btn-primary"><?= e(t('Desa')) ?></button>
    <a href="/familia" class="btn-ghost"><?= e(t('Cancel·la')) ?></a>
  </div>
</form>
<?php if ($traveler): ?>
  <form method="post" action="/familia/viatgers/<?= e($traveler['id']) ?>/esborra" class="mt-10" x-data="confirmSubmit" data-message="<?= e(t('Segur que vols esborrar :name?', ['name' => $traveler['display_name']])) ?>" x-on:submit="confirm">
    <?= csrf_field() ?>
    <button type="submit" class="btn-ghost text-danger"><?= icon('trash', 'size-4') ?><?= e(t('Esborra el viatger')) ?></button>
  </form>
<?php endif; ?>
