<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed> $run */
/** @var array{status: string, progress: int, label: string, finished: bool} $status */
/** @var array<string, mixed>|null $window */
/** @var list<array<string, mixed>> $cards */
$view->extends('layouts.app', ['title' => t('Propostes')]);
?>
<p class="kicker"><?= e(t('Propostes')) ?></p>
<h1 class="mt-2 text-4xl">
  <?php if ($window !== null): ?>
    <?= th($window['kind'] === 'trip' ? 'Viatge del :date' : 'Escapada del :date', ['date' => '<em>' . e(format_date((string) $window['starts_on'], false)) . '</em>']) ?>
  <?php else: ?>
    <?= e(t('Propostes')) ?>
  <?php endif; ?>
</h1>
<?php if (!empty($run['notice'])): ?>
  <p class="mt-4 flex max-w-3xl items-start gap-2 text-sm text-ink-soft"><?= icon('info-circle', 'size-5 shrink-0') ?><span><?= e(\App\Services\Engine\ProposalPresenter::runText((string) $run['notice'])) ?></span></p>
<?php endif; ?>

<?php if (!$status['finished']): ?>
  <?= $view->partial('proposals._progress', ['url' => '/propostes/execucions/' . (int) $run['id'] . '/estat', 'status' => $status,
      'heading' => t('Estem preparant les propostes')]) ?>
<?php elseif ($run['status'] === 'failed'): ?>
  <div class="panel mt-6">
    <h2 class="flex items-center gap-2 text-xl"><?= icon('alert-triangle') ?><?= e(t('No s\'han pogut preparar')) ?></h2>
    <p class="mt-2 text-ink-soft"><?= e($status['label']) ?></p>
    <?php $clone = \App\Repositories\Family\ProposalRunRepository::state($run)['clone'] ?? null; ?>
    <?php if ($clone !== null): ?>
      <a href="/compartits/<?= e($clone['share_id']) ?>" class="btn-ghost mt-4"><?= icon('chevron-right', 'size-4') ?><?= e(t('Torna a la proposta compartida')) ?></a>
    <?php elseif ($window !== null): ?>
      <form method="post" action="/calendari/<?= e($window['id']) ?>/propostes" class="mt-4">
        <?= csrf_field() ?>
        <button type="submit" class="btn-primary"><?= icon('refresh', 'size-4') ?><?= e(t('Torna-ho a provar')) ?></button>
      </form>
    <?php endif; ?>
  </div>
<?php elseif ($cards === []): ?>
  <p class="mt-6 text-ink-soft"><?= e(t('No hi ha propostes noves per a aquestes dates (potser ja les teniu guardades).')) ?></p>
<?php else: ?>
  <p class="mt-3 text-ink-soft"><?= e(t('Ordenades per encaix amb la vostra família. Els preus marcats com a estimats es confirmen a la web del proveïdor.')) ?></p>
  <div class="mt-6 grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
    <?php foreach ($cards as $card): ?>
      <?= $view->partial('components.proposal-card', ['p' => $card]) ?>
    <?php endforeach; ?>
  </div>
  <?php if ($window !== null): ?>
    <form method="post" action="/calendari/<?= e($window['id']) ?>/propostes" class="mt-8">
      <?= csrf_field() ?>
      <button type="submit" class="btn-ghost"><?= icon('refresh', 'size-4') ?><?= e(t('Genera\'n de noves')) ?></button>
    </form>
  <?php endif; ?>
<?php endif; ?>
