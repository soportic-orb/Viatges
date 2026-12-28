<?php
/**
 * Targeta de resum d'una proposta (guardades de la pàgina principal): foto baixa, nom, dates,
 * encaix i total. El detall i les accions són a la pàgina de la proposta i a Guardats.
 *
 * @var \App\Core\View $view
 * @var array<string, mixed> $p Dades de ProposalPresenter::card
 */
$stripe = !empty($p['campervan']) ? ' card-campervan' : (($p['kind'] ?? 'trip') === 'getaway' ? ' card-getaway' : '');
?>
<article class="card<?= $stripe ?> flex flex-col">
  <?= $view->partial('components.photo', ['photo' => $p['photo'] ?? null, 'name' => $p['name'], 'class' => 'aspect-[16/7]', 'fallbackLabel' => false, 'href' => $p['url'] ?? null]) ?>
  <div class="flex flex-1 flex-col gap-2 p-4">
    <p class="kicker"><?= e($p['kicker']) ?><?php if (!empty($p['planned'])): ?> · <?= e(t('Ho farem')) ?><?php endif; ?></p>
    <h3 class="font-display text-lg font-semibold leading-snug">
      <a href="<?= e($p['url']) ?>" class="text-ink"><?= e($p['name']) ?></a>
    </h3>
    <p class="text-sm text-ink-soft"><?= e($p['dates']) ?></p>
    <div class="mt-auto flex items-center justify-between gap-2 border-t border-line pt-2">
      <div>
        <p class="font-display text-lg font-semibold"><span class="sr-only"><?= e(t($p['is_estimate'] ? 'Total estimat' : 'Total')) ?>: </span><?= e(format_eur($p['total_cents'])) ?></p>
        <?php if ($p['is_estimate']): ?><p class="text-xs text-ink-soft"><?= e(t('Preu estimat')) ?></p><?php endif; ?>
      </div>
      <p class="rounded-full bg-surface-alt px-2.5 py-0.5 text-xs font-bold"><span class="sr-only"><?= e(t('Encaix:')) ?> </span><?= e($p['fit']) ?>%</p>
    </div>
  </div>
</article>
