<?php
/**
 * Botó de descartar amb finestra modal per triar el motiu (0.16.0): ja hi hem estat, no ens agrada
 * o per més endavant. Sense JavaScript, el botó no fa res: el formulari és dins del <dialog>.
 *
 * @var \App\Core\View $view
 * @var int $id Proposta
 * @var string $name Nom de la destinació (per a les etiquetes accessibles)
 * @var string $back Camí de tornada
 * @var bool|null $compact Botó d'icona (targetes) o amb text (detall)
 * @var string|null $buttonClass
 */
$compact ??= true;
$buttonClass ??= 'btn-ghost w-11 px-0';
$titleId = 'descarta-' . (int) $id;
$reasons = [
    'been' => [t('Ja hi hem estat'), t('No us la tornarem a proposar.')],
    'dislike' => [t('No ens agrada'), t('No us la tornarem a proposar.')],
    'later' => [t('Per més endavant'), t('No la proposarem per a aquestes dates, però sí en un altre moment.')],
];
?>
<div x-data="modal">
  <button type="button" class="<?= e($buttonClass) ?>" @click="show"<?php if ($compact): ?> aria-label="<?= e(t('Descarta: :name', ['name' => $name])) ?>"<?php endif; ?>>
    <?= icon('x', $compact ? 'size-5' : 'size-4') ?><?php if (!$compact): ?><?= e(t('Descarta')) ?><?php endif; ?>
  </button>
  <dialog x-ref="dialog" class="m-auto w-[min(30rem,calc(100%-2rem))] rounded-card border border-line bg-surface p-0 text-left text-ink backdrop:bg-black/50" aria-labelledby="<?= e($titleId) ?>">
    <form method="post" action="/propostes/<?= e($id) ?>/descarta" class="grid gap-4 p-6">
      <?= csrf_field() ?>
      <input type="hidden" name="back" value="<?= e($back) ?>">
      <div class="flex items-start justify-between gap-3">
        <h2 id="<?= e($titleId) ?>" class="text-xl"><?= th('Per què descarteu :name?', ['name' => '<em>' . e($name) . '</em>']) ?></h2>
        <button type="button" class="btn-ghost w-11 shrink-0 px-0" @click="hide" aria-label="<?= e(t('Tanca')) ?>"><?= icon('x', 'size-5') ?></button>
      </div>
      <fieldset class="grid gap-2">
        <legend class="sr-only"><?= e(t('Motiu')) ?></legend>
        <?php foreach ($reasons as $value => [$label, $hint]): ?>
          <label class="flex min-h-11 cursor-pointer items-start gap-3 rounded-2xl border border-line px-4 py-3 has-[:checked]:border-accent-btn has-[:checked]:bg-surface-alt">
            <input type="radio" name="reason" value="<?= e($value) ?>" required class="mt-1 size-4 shrink-0 accent-[var(--accent-btn)]">
            <span><span class="block font-semibold"><?= e($label) ?></span><span class="block text-sm text-ink-soft"><?= e($hint) ?></span></span>
          </label>
        <?php endforeach; ?>
      </fieldset>
      <div class="flex flex-wrap gap-2">
        <button type="submit" class="btn-primary"><?= icon('x', 'size-4') ?><?= e(t('Descarta')) ?></button>
        <button type="button" class="btn-ghost" @click="hide"><?= e(t('Cancel·la')) ?></button>
      </div>
    </form>
  </dialog>
</div>
