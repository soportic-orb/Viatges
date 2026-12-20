<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed> $p */
/** @var array<string, mixed> $card */
/** @var list<array<string, mixed>> $items */
/** @var array<string, mixed>|null $composition */
/** @var array<string, array{value: float, weight: int, label: string}> $breakdown */
use App\Services\Engine\ProposalPresenter;

$view->extends('layouts.app', ['title' => (string) $p['destination_name']]);
$byKind = ['transport' => [], 'lodging' => [], 'activity' => [], 'day' => []];
$byId = [];
foreach ($items as $it) {
    $byKind[$it['kind']][] = $it;
    $byId[(int) $it['id']] = $it;
}
$priceLine = static function (array $it): string {
    if ($it['price_cents'] === null) {
        return '';
    }
    return format_eur((int) $it['price_cents']);
};
?>
<p class="kicker"><?= e($card['kicker']) ?></p>
<h1 class="mt-2 text-4xl"><em><?= e($p['destination_name']) ?></em></h1>
<p class="mt-2 text-ink-soft"><?= e($card['dates']) ?></p>

<div class="mt-6 grid gap-8 lg:grid-cols-[minmax(0,1fr)_22rem]">
  <div class="min-w-0">
    <div class="card overflow-hidden">
      <?= $view->partial('components.photo', ['photo' => $card['photo'], 'name' => (string) $p['destination_name'], 'class' => 'aspect-[16/9]']) ?>
    </div>

    <section class="mt-8" aria-labelledby="pla">
      <h2 id="pla" class="section-title">Per què us el proposo</h2>
      <?php if ($p['compose_status'] === 'done' && is_array($composition)): ?>
        <p class="mt-3 max-w-3xl"><?= e($composition['why'] ?? '') ?></p>
        <h3 class="mt-8 text-xl">Pla dia a dia</h3>
        <ol class="mt-3 grid gap-3">
          <?php foreach ($byKind['day'] as $day): ?>
            <li class="panel">
              <p class="kicker">Dia <?= e($day['day_number']) ?></p>
              <h4 class="mt-1 text-lg font-semibold"><?= e($day['title']) ?></h4>
              <p class="mt-1 text-ink-soft"><?= e($day['data']['summary'] ?? '') ?></p>
              <?php $acts = array_filter(array_map(static fn ($id) => $byId[(int) $id] ?? null, (array) ($day['data']['activity_item_ids'] ?? []))); ?>
              <?php if ($acts !== []): ?>
                <ul class="mt-2 flex flex-wrap gap-2">
                  <?php foreach ($acts as $a): ?><li class="tag"><?= icon('ticket', 'size-4') ?><?= e($a['title']) ?></li><?php endforeach; ?>
                </ul>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ol>
        <?php if (!empty($composition['tips'])): ?>
          <h3 class="mt-8 text-xl">Consells</h3>
          <ul class="mt-2 list-disc pl-5 text-ink-soft">
            <?php foreach ((array) $composition['tips'] as $tip): ?><li><?= e($tip) ?></li><?php endforeach; ?>
          </ul>
        <?php endif; ?>
      <?php elseif ($p['compose_status'] === 'failed'): ?>
        <p class="mt-3 text-ink-soft"><?= e($p['reason'] ?? '') ?></p>
        <div class="panel mt-4">
          <p>Ara mateix no s'ha pogut preparar el pla dia a dia.</p>
          <form method="post" action="/propostes/<?= e($p['id']) ?>/composa" class="mt-3">
            <?= csrf_field() ?>
            <button type="submit" class="btn-primary"><?= icon('refresh', 'size-4') ?>Torna-ho a provar</button>
          </form>
        </div>
      <?php else: ?>
        <p class="mt-3 text-ink-soft"><?= e($p['reason'] ?? '') ?></p>
        <?= $view->partial('proposals._progress', ['url' => '/propostes/' . (int) $p['id'] . '/estat',
            'status' => ['progress' => 50, 'label' => 'Preparant el pla dia a dia'], 'heading' => 'Preparant el pla dia a dia']) ?>
      <?php endif; ?>
    </section>

    <section class="mt-10" aria-labelledby="activitats">
      <h2 id="activitats" class="section-title">Activitats per a la seva edat</h2>
      <?php if ($byKind['activity'] === []): ?>
        <p class="mt-3 text-ink-soft">No s'han trobat activitats a la zona.</p>
      <?php else: ?>
        <ul class="mt-3 grid gap-2 sm:grid-cols-2">
          <?php foreach ($byKind['activity'] as $a): ?>
            <li class="panel py-3">
              <p class="font-semibold"><?php if ($a['booking_url']): ?><a href="<?= e($a['booking_url']) ?>" rel="noopener" target="_blank"><?= e($a['title']) ?></a><?php else: ?><?= e($a['title']) ?><?php endif; ?></p>
              <p class="text-sm text-ink-soft">
                <?= !empty($a['data']['is_free']) ? 'Gratuïta' : 'De pagament' ?>
                <?php if (!empty($a['data']['duration_min'])): ?> · uns <?= e(ProposalPresenter::minutes((int) $a['data']['duration_min'])) ?><?php endif; ?>
              </p>
            </li>
          <?php endforeach; ?>
        </ul>
        <p class="mt-2 text-xs text-ink-soft">Dades de llocs: <?= e($byKind['activity'][0]['data']['attribution'] ?? '© OpenStreetMap contributors (ODbL)') ?></p>
      <?php endif; ?>
    </section>
  </div>

  <aside class="grid content-start gap-6">
    <section class="panel" aria-labelledby="preu">
      <h2 id="preu" class="text-xl">Desglossament del preu</h2>
      <dl class="mt-3 grid gap-3 text-sm">
        <?php foreach (array_merge($byKind['transport'], $byKind['lodging']) as $it): ?>
          <?php $included = $it['kind'] === 'transport' || !empty($it['data']['included_in_total']); ?>
          <div class="flex items-start justify-between gap-3 <?= $included ? '' : 'text-ink-soft' ?>">
            <dt class="min-w-0">
              <span class="flex items-center gap-1 font-semibold"><?= icon($it['kind'] === 'transport' ? (ProposalPresenter::MODE_ICONS[$it['data']['mode'] ?? ''] ?? 'route-2') : 'bed', 'size-4 shrink-0') ?><?= e($it['title']) ?></span>
              <span class="block">
                <?php if ($it['price_kind'] === 'consulted'): ?>Consultat el <?= e(format_datetime($it['consulted_at'])) ?>
                <?php else: ?>Estimat<?= !empty($it['data']['method']) ? ': ' . e($it['data']['method']) : '' ?><?php endif; ?>
                <?php if (!$included): ?> · alternativa<?php endif; ?>
              </span>
              <?php if ($it['booking_url']): ?><a href="<?= e($it['booking_url']) ?>" rel="noopener" target="_blank" class="inline-flex min-h-11 items-center gap-1">Mira-ho al proveïdor<?= icon('external-link', 'size-4') ?></a><?php endif; ?>
            </dt>
            <dd class="shrink-0 font-semibold"><?= e($priceLine($it)) ?></dd>
          </div>
        <?php endforeach; ?>
      </dl>
      <div class="mt-4 flex items-end justify-between border-t border-line pt-3">
        <p class="text-sm text-ink-soft">Total<?= $p['total_is_estimate'] ? ' estimat' : '' ?></p>
        <p class="font-display text-3xl font-semibold"><?= e(format_eur((int) $p['total_cents'])) ?></p>
      </div>
      <p class="mt-2 text-xs text-ink-soft">Àpats no inclosos. No reservem ni cobrem res: els enllaços porten a la web del proveïdor.</p>
    </section>

    <?php if ($breakdown !== []): ?>
      <section class="panel" aria-labelledby="encaix">
        <h2 id="encaix" class="text-xl">Encaix: <?= e($p['score']) ?>%</h2>
        <ul class="mt-3 grid gap-3 text-sm">
          <?php foreach ($breakdown as $b): ?>
            <li>
              <div class="flex justify-between gap-2"><span><?= e($b['label']) ?></span><span class="font-semibold"><?= (int) round($b['value'] * 100) ?>%</span></div>
              <progress class="progress-bar mt-1 h-2" max="100" value="<?= (int) round($b['value'] * 100) ?>" aria-label="<?= e($b['label']) ?>"></progress>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>
  </aside>
</div>
