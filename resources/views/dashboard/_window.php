<?php
/**
 * Bloc d'una finestra de disponibilitat amb les seves propostes.
 *
 * @var \App\Core\View $view
 * @var array{window: array<string, mixed>, run: ?array<string, mixed>, cards: list<array<string, mixed>>, running: bool} $g
 * @var string $back
 * @var bool $compact Targetes d'escapada (compactes)
 * @var int|null $limit Màxim de targetes
 */
$w = $g['window'];
$limit ??= null;
$cards = $limit !== null ? array_slice($g['cards'], 0, $limit) : $g['cards'];
$nights = (int) (new DateTimeImmutable((string) $w['starts_on']))->diff(new DateTimeImmutable((string) $w['ends_on']))->days;
$headingId = 'finestra-' . (int) $w['id'];
?>
<section class="mt-8" aria-labelledby="<?= e($headingId) ?>">
  <div class="flex flex-wrap items-end justify-between gap-3 border-b border-line pb-3">
    <div>
      <p class="kicker"><?= $w['kind'] === 'trip' ? 'Viatge' : 'Escapada' ?><?= $nights > 0 ? ' · ' . $nights . ($nights === 1 ? ' nit' : ' nits') : '' ?></p>
      <h3 id="<?= e($headingId) ?>" class="mt-1 font-display text-xl font-semibold">
        <?= e(format_date((string) $w['starts_on'])) ?><?php if ($w['starts_on'] !== $w['ends_on']): ?> – <?= e(format_date((string) $w['ends_on'])) ?><?php endif; ?>
      </h3>
      <?php if (!empty($w['note'])): ?><p class="text-sm text-ink-soft"><?= e($w['note']) ?></p><?php endif; ?>
    </div>
    <?php if ($g['running']): ?>
      <a href="/propostes/execucions/<?= e($g['run']['id']) ?>" class="btn-ghost text-sm"><?= icon('clock', 'size-4') ?>Preparant propostes…</a>
    <?php elseif ($g['cards'] !== [] || $g['run'] !== null): ?>
      <form method="post" action="/calendari/<?= e($w['id']) ?>/propostes">
        <?= csrf_field() ?>
        <button type="submit" class="btn-ghost text-sm"><?= icon('refresh', 'size-4') ?>Genera'n de noves<span class="sr-only"> per al <?= e(format_date((string) $w['starts_on'], false)) ?></span></button>
      </form>
    <?php endif; ?>
  </div>

  <?php if ($cards !== []): ?>
    <div class="mt-4 grid gap-5 <?= $compact ? 'lg:grid-cols-2' : 'sm:grid-cols-2 xl:grid-cols-3' ?>">
      <?php foreach ($cards as $card): ?>
        <?= $view->partial($compact ? 'components.getaway-card' : 'components.proposal-card', ['p' => $card, 'back' => $back]) ?>
      <?php endforeach; ?>
    </div>
    <?php if ($limit !== null && count($g['cards']) > $limit): ?>
      <p class="mt-3"><a href="/escapades">Veure les <?= count($g['cards']) ?> propostes d'aquest cap de setmana</a></p>
    <?php endif; ?>
  <?php elseif ($g['running']): ?>
    <p class="mt-3 text-ink-soft">Estem buscant propostes per a aquestes dates.</p>
  <?php elseif ($g['run'] !== null && $g['run']['status'] === 'failed'): ?>
    <p class="mt-3 text-ink-soft"><?= e($g['run']['error'] ?? 'No s\'han pogut preparar les propostes.') ?></p>
  <?php else: ?>
    <div class="panel mt-4 flex flex-wrap items-center justify-between gap-3">
      <p class="text-ink-soft"><?= $g['run'] !== null ? 'No hi ha propostes vigents per a aquestes dates.' : 'Encara no hi ha propostes per a aquestes dates.' ?></p>
      <form method="post" action="/calendari/<?= e($w['id']) ?>/propostes">
        <?= csrf_field() ?>
        <button type="submit" class="btn-primary"><?= icon('search', 'size-4') ?>Genera propostes<span class="sr-only"> per al <?= e(format_date((string) $w['starts_on'], false)) ?></span></button>
      </form>
    </div>
  <?php endif; ?>
</section>
