<?php
/**
 * Targeta de proposta de viatge o escapada.
 *
 * @var \App\Core\View $view
 * @var array{name: string, kicker: string, dates: string, fit: int, transport: string, transport_icon: string,
 *            lodging: string, activities: int, total_cents: int, is_estimate: bool, delta_cents: int,
 *            campervan?: bool, photo?: array<string, mixed>|null, url?: string} $p
 */
$deltaDown = $p['delta_cents'] < 0;
?>
<article class="card<?= !empty($p['campervan']) ? ' card-campervan' : '' ?> flex flex-col">
  <?= $view->partial('components.photo', ['photo' => $p['photo'] ?? null, 'name' => $p['name'], 'class' => 'aspect-[16/10]']) ?>
  <div class="flex flex-1 flex-col gap-3 p-5">
    <div class="flex items-start justify-between gap-3">
      <div>
        <p class="kicker"><?= e($p['kicker']) ?></p>
        <h3 class="mt-1 font-display text-xl font-semibold">
          <?php if (!empty($p['url'])): ?><a href="<?= e($p['url']) ?>" class="text-ink"><?= e($p['name']) ?></a><?php else: ?><?= e($p['name']) ?><?php endif; ?>
        </h3>
        <p class="text-sm text-ink-soft"><?= e($p['dates']) ?></p>
      </div>
      <p class="shrink-0 rounded-full bg-surface-alt px-3 py-1 text-sm font-bold" aria-label="Encaix <?= e($p['fit']) ?> per cent"><?= e($p['fit']) ?>%</p>
    </div>
    <ul class="flex flex-wrap gap-2">
      <li class="tag"><?= icon($p['transport_icon'], 'size-4') ?><?= e($p['transport']) ?></li>
      <li class="tag"><?= icon('bed', 'size-4') ?><?= e($p['lodging']) ?></li>
      <li class="tag"><?= icon('ticket', 'size-4') ?><?= e($p['activities']) ?> activitats per a la seva edat</li>
    </ul>
    <div class="mt-auto flex items-end justify-between gap-3 border-t border-line pt-3">
      <div>
        <p class="text-xs text-ink-soft">Total estimat</p>
        <p class="font-display text-2xl font-semibold"><?= e(format_eur($p['total_cents'])) ?></p>
        <?php if ($p['is_estimate']): ?><span class="badge-estimate">Preu estimat</span><?php endif; ?>
      </div>
      <?php if ($p['delta_cents'] !== 0): ?>
        <p class="inline-flex items-center gap-1 text-sm font-semibold <?= $deltaDown ? 'text-accent-ink' : 'text-ink-soft' ?>">
          <?= icon($deltaDown ? 'arrow-down-right' : 'arrow-up-right', 'size-4') ?>
          <?= e(($deltaDown ? '−' : '+') . format_eur(abs($p['delta_cents']))) ?>
          <span class="sr-only"><?= $deltaDown ? 'menys que fa una setmana' : 'més que fa una setmana' ?></span>
        </p>
      <?php endif; ?>
    </div>
  </div>
</article>
