<?php
/**
 * Bloc d'una finestra de disponibilitat amb les seves propostes.
 *
 * @var \App\Core\View $view
 * @var array{window: array<string, mixed>, run: ?array<string, mixed>, cards: list<array<string, mixed>>, running: bool} $g
 * @var string $back
 * @var bool $compact Targetes d'escapada (compactes)
 * @var int|null $limit Màxim de targetes
 * @var string|null $idPrefix Prefix de l'id del títol (per si la finestra surt dues vegades a la pàgina)
 */
$w = $g['window'];
$limit ??= null;
$idPrefix ??= 'finestra-';
$cards = $limit !== null ? array_slice($g['cards'], 0, $limit) : $g['cards'];
$nights = (int) (new DateTimeImmutable((string) $w['starts_on']))->diff(new DateTimeImmutable((string) $w['ends_on']))->days;
$headingId = $idPrefix . (int) $w['id'];
?>
<section class="mt-8" aria-labelledby="<?= e($headingId) ?>">
  <div class="flex flex-wrap items-end justify-between gap-3 border-b border-line pb-3">
    <div>
      <p class="kicker"><?= e(t($w['kind'] === 'trip' ? 'Viatge' : 'Escapada')) ?><?= $nights > 0 ? ' · ' . e(tn(':n nit', ':n nits', $nights)) : '' ?></p>
      <h3 id="<?= e($headingId) ?>" class="mt-1 font-display text-xl font-semibold">
        <?= e(format_date((string) $w['starts_on'])) ?><?php if ($w['starts_on'] !== $w['ends_on']): ?> – <?= e(format_date((string) $w['ends_on'])) ?><?php endif; ?>
      </h3>
      <?php if (!empty($w['note'])): ?><p class="text-sm text-ink-soft"><?= e($w['note']) ?></p><?php endif; ?>
    </div>
    <?php if ($g['running']): ?>
      <a href="/propostes/execucions/<?= e($g['run']['id']) ?>" class="btn-ghost text-sm"><?= icon('clock', 'size-4') ?><?= e(t('Preparant propostes…')) ?></a>
    <?php elseif ($g['cards'] !== [] || $g['run'] !== null): ?>
      <form method="post" action="/calendari/<?= e($w['id']) ?>/propostes">
        <?= csrf_field() ?>
        <button type="submit" class="btn-ghost text-sm"><?= icon('refresh', 'size-4') ?><?= e(t('Genera\'n de noves')) ?><span class="sr-only"> <?= e(t('per al :date', ['date' => format_date((string) $w['starts_on'], false)])) ?></span></button>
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
      <p class="mt-3"><a href="/escapades"><?= e(t('Veure les :n propostes d\'aquest cap de setmana', ['n' => count($g['cards'])])) ?></a></p>
    <?php endif; ?>
  <?php elseif ($g['running']): ?>
    <p class="mt-3 text-ink-soft"><?= e(t('Estem buscant propostes per a aquestes dates.')) ?></p>
  <?php elseif ($g['run'] !== null && $g['run']['status'] === 'failed'): ?>
    <p class="mt-3 text-ink-soft"><?= e(($g['run']['error'] ?? '') !== '' ? \App\Services\Engine\ProposalPresenter::runText((string) $g['run']['error']) : t('No s\'han pogut preparar les propostes.')) ?></p>
  <?php else: ?>
    <div class="panel mt-4 flex flex-wrap items-center justify-between gap-3">
      <p class="text-ink-soft"><?= e($g['run'] !== null ? t('No hi ha propostes vigents per a aquestes dates.') : t('Encara no hi ha propostes per a aquestes dates.')) ?></p>
      <form method="post" action="/calendari/<?= e($w['id']) ?>/propostes">
        <?= csrf_field() ?>
        <button type="submit" class="btn-primary"><?= icon('search', 'size-4') ?><?= e(t('Genera propostes')) ?><span class="sr-only"> <?= e(t('per al :date', ['date' => format_date((string) $w['starts_on'], false)])) ?></span></button>
      </form>
    </div>
  <?php endif; ?>
</section>
