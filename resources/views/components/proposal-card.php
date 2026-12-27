<?php
/**
 * Targeta de proposta de viatge o escapada.
 *
 * @var \App\Core\View $view
 * @var array{name: string, kicker: string, dates: string, fit: int, transport: string, transport_icon: string,
 *            lodging: string, activities: int, total_cents: int, is_estimate: bool, delta_cents: int,
 *            campervan?: bool, photo?: array<string, mixed>|null, url?: string, id?: int, status?: string, kind?: string} $p
 * @var string|null $back Si s'indica, es mostren les accions de guardar i descartar
 */
$deltaDown = $p['delta_cents'] < 0;
$back ??= null;
$stripe = !empty($p['campervan']) ? ' card-campervan' : (($p['kind'] ?? 'trip') === 'getaway' ? ' card-getaway' : '');
?>
<article class="card<?= $stripe ?> flex flex-col">
  <?= $view->partial('components.photo', ['photo' => $p['photo'] ?? null, 'name' => $p['name'], 'class' => 'aspect-[16/10]']) ?>
  <div class="flex flex-1 flex-col gap-3 p-5">
    <div class="flex items-start justify-between gap-3">
      <div class="min-w-0">
        <p class="kicker"><?= e($p['kicker']) ?><?php if (!empty($p['planned'])): ?> · <?= e(t('Ho farem')) ?><?php elseif (($p['status'] ?? '') === 'saved'): ?> · <?= e(t('Guardada')) ?><?php endif; ?></p>
        <h3 class="mt-1 font-display text-xl font-semibold">
          <?php if (!empty($p['url'])): ?><a href="<?= e($p['url']) ?>" class="text-ink"><?= e($p['name']) ?></a><?php else: ?><?= e($p['name']) ?><?php endif; ?>
        </h3>
        <p class="text-sm text-ink-soft"><?= e($p['dates']) ?></p>
      </div>
      <p class="shrink-0 rounded-full bg-surface-alt px-3 py-1 text-sm font-bold"><span class="sr-only"><?= e(t('Encaix:')) ?> </span><?= e($p['fit']) ?>%</p>
    </div>
    <?php if (!empty($p['why_now']) && !empty($p['season'])): ?>
      <p class="flex gap-2 text-sm text-ink-soft">
        <span class="mt-0.5 shrink-0 text-accent-ink"><?= icon($p['season']['icon'], 'size-4') ?></span>
        <span><span class="font-semibold text-ink"><?= e(t('Per què ara (:season):', ['season' => mb_strtolower($p['season']['label'])])) ?></span> <?= e($p['why_now']) ?></span>
      </p>
    <?php endif; ?>
    <ul class="flex flex-wrap gap-2" aria-label="<?= e(t('Resum')) ?>">
      <li class="tag"><?= icon($p['transport_icon'], 'size-4') ?><?= e($p['transport']) ?></li>
      <li class="tag"><?= icon('bed', 'size-4') ?><?= e($p['lodging']) ?></li>
      <li class="tag"><?= icon('ticket', 'size-4') ?><?= e(tn(':n activitat per a la seva edat', ':n activitats per a la seva edat', (int) $p['activities'])) ?></li>
    </ul>
    <div class="mt-auto flex items-end justify-between gap-3 border-t border-line pt-3">
      <div>
        <p class="text-xs text-ink-soft"><?= e(t($p['is_estimate'] ? 'Total estimat' : 'Total')) ?></p>
        <p class="font-display text-2xl font-semibold"><?= e(format_eur($p['total_cents'])) ?></p>
        <?php if ($p['is_estimate']): ?><span class="badge-estimate"><?= e(t('Preu estimat')) ?></span><?php endif; ?>
      </div>
      <div class="flex flex-col items-end gap-2">
        <?php if ($p['delta_cents'] !== 0): ?>
          <p class="inline-flex items-center gap-1 text-sm font-semibold <?= $deltaDown ? 'text-accent-ink' : 'text-ink-soft' ?>">
            <?= icon($deltaDown ? 'arrow-down-right' : 'arrow-up-right', 'size-4') ?>
            <?= e(($deltaDown ? '−' : '+') . format_eur(abs($p['delta_cents']))) ?>
            <span class="sr-only"><?= e(t($deltaDown ? 'menys que fa una setmana' : 'més que fa una setmana')) ?></span>
          </p>
        <?php endif; ?>
        <?php if ($back !== null && isset($p['id'])): ?>
          <?= $view->partial('components.proposal-actions', ['p' => $p, 'back' => $back]) ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</article>
