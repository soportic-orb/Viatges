<?php
/**
 * Targeta compacta d'escapada o de viatge (foto petita al costat; apilada en mòbil). La franja superior
 * segueix el tipus, com a la targeta gran.
 *
 * @var \App\Core\View $view
 * @var array<string, mixed> $p Dades de ProposalPresenter::card
 * @var string|null $back
 */
$back ??= null;
$stripe = !empty($p['campervan']) ? ' card-campervan' : (($p['kind'] ?? 'getaway') === 'getaway' ? ' card-getaway' : '');
?>
<article class="card<?= $stripe ?> grid sm:grid-cols-[10rem_minmax(0,1fr)]">
  <?= $view->partial('components.photo', ['photo' => $p['photo'] ?? null, 'name' => $p['name'], 'class' => 'aspect-[16/9] sm:aspect-auto sm:h-full sm:min-h-40', 'href' => $p['url'] ?? null]) ?>
  <div class="flex min-w-0 flex-col gap-2 p-4">
    <div class="flex items-start justify-between gap-3">
      <div class="min-w-0">
        <p class="kicker"><?= e($p['kicker']) ?><?php if (!empty($p['planned'])): ?> · <?= e(t('Ho farem')) ?><?php elseif (($p['status'] ?? '') === 'saved'): ?> · <?= e(t('Guardada')) ?><?php endif; ?></p>
        <h3 class="mt-1 font-display text-lg font-semibold"><a href="<?= e($p['url']) ?>" class="text-ink"><?= e($p['name']) ?></a></h3>
      </div>
      <p class="shrink-0 rounded-full bg-surface-alt px-3 py-1 text-sm font-bold"><span class="sr-only"><?= e(t('Encaix:')) ?> </span><?= e($p['fit']) ?>%</p>
    </div>
    <?php if (!empty($p['why_now']) && !empty($p['season'])): ?>
      <p class="flex gap-2 text-sm text-ink-soft">
        <span class="mt-0.5 shrink-0 text-accent-ink"><?= icon($p['season']['icon'], 'size-4') ?></span>
        <span class="line-clamp-2"><span class="sr-only"><?= e(t('Per què ara (:season):', ['season' => mb_strtolower($p['season']['label'])])) ?> </span><?= e($p['why_now']) ?></span>
      </p>
    <?php endif; ?>
    <ul class="flex flex-wrap gap-2" aria-label="<?= e(t('Resum')) ?>">
      <li class="tag"><?= icon($p['transport_icon'], 'size-4') ?><?= e($p['transport']) ?></li>
      <li class="tag"><?= icon('ticket', 'size-4') ?><?= e(tn(':n activitat', ':n activitats', (int) $p['activities'])) ?></li>
    </ul>
    <div class="mt-auto flex items-end justify-between gap-3">
      <div>
        <p class="text-xs text-ink-soft"><?= e(t($p['is_estimate'] ? 'Total estimat' : 'Total')) ?></p>
        <p class="font-display text-2xl font-semibold"><?= e(format_eur($p['total_cents'])) ?></p>
      </div>
      <?php if ($back !== null): ?><?= $view->partial('components.proposal-actions', ['p' => $p, 'back' => $back]) ?><?php endif; ?>
    </div>
  </div>
</article>
