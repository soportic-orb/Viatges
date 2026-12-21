<?php
/**
 * Formulari «Agendar» (desplegable sense JavaScript): dia, hora opcional i nota.
 *
 * @var string $action URL del POST
 * @var string $back Pàgina on tornar
 * @var string $name Nom de l'activitat (per als lectors de pantalla)
 * @var string $today AAAA-MM-DD
 * @var string $idPrefix Prefix únic dels camps
 */
$max = (new DateTimeImmutable($today))->modify('+2 years')->format('Y-m-d');
?>
<details class="plan-form">
  <summary class="btn-ghost text-sm"><?= icon('calendar-plus', 'size-4') ?><?= e(t('Agendar')) ?><span class="sr-only"> <?= e($name) ?></span></summary>
  <form method="post" action="<?= e($action) ?>" class="mt-3 grid gap-3 rounded-card border border-line bg-surface-alt/50 p-3">
    <?= csrf_field() ?>
    <input type="hidden" name="back" value="<?= e($back) ?>">
    <div class="grid grid-cols-2 gap-3">
      <div>
        <label class="field-label" for="<?= e($idPrefix) ?>-dia"><?= e(t('Dia')) ?></label>
        <input class="field-input" type="date" id="<?= e($idPrefix) ?>-dia" name="planned_on" required min="<?= e($today) ?>" max="<?= e($max) ?>">
      </div>
      <div>
        <label class="field-label" for="<?= e($idPrefix) ?>-hora"><?= e(t('Hora (opcional)')) ?></label>
        <input class="field-input" type="time" id="<?= e($idPrefix) ?>-hora" name="starts_at">
      </div>
    </div>
    <div>
      <label class="field-label" for="<?= e($idPrefix) ?>-nota"><?= e(t('Nota (opcional)')) ?></label>
      <input class="field-input" type="text" id="<?= e($idPrefix) ?>-nota" name="note" maxlength="255">
    </div>
    <div><button type="submit" class="btn-primary text-sm"><?= icon('calendar-plus', 'size-4') ?><?= e(t('Afegeix al calendari')) ?></button></div>
  </form>
</details>
