<?php
/** @var \App\Core\View $view */
/** @var list<array<string, mixed>> $incoming */
/** @var list<array<string, mixed>> $outgoing */
/** @var bool $isAdmin */
$view->extends('layouts.app', ['title' => t('Compartits')]);
?>
<p class="kicker"><?= e(t('Compartits')) ?></p>
<h1 class="mt-2 text-4xl"><?= th('Compartits :em', ['em' => '<em>' . e(t('amb nosaltres')) . '</em>']) ?></h1>
<p class="mt-2 max-w-2xl text-ink-soft"><?= e(t('Propostes que altres famílies us han compartit. Podeu veure-les, comentar-les i, si ho permeten, clonar-les per recalcular-les amb les vostres dades.')) ?></p>

<?php if ($incoming === []): ?>
  <p class="panel mt-6"><?= e(t('Encara no us han compartit cap proposta.')) ?></p>
<?php else: ?>
  <ul class="mt-6 grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
    <?php foreach ($incoming as $s): ?>
      <li class="card<?= $s['kind'] === 'getaway' ? ' card-getaway' : '' ?> flex flex-col">
        <?= $view->partial('components.photo', ['photo' => $s['photo'], 'name' => $s['name'], 'class' => 'aspect-[16/10]', 'href' => '/compartits/' . (int) $s['share_id']]) ?>
        <div class="flex flex-1 flex-col gap-3 p-5">
          <div>
            <p class="kicker"><?= e($s['to_all'] ? t('De :family · per a totes les famílies', ['family' => $s['owner_name']]) : t('De :family', ['family' => $s['owner_name']])) ?></p>
            <h2 class="mt-1 font-display text-xl font-semibold"><a href="/compartits/<?= e($s['share_id']) ?>" class="text-ink"><?= e($s['name']) ?></a></h2>
            <p class="text-sm text-ink-soft"><?= e($s['kind'] === 'trip' ? t('Viatge') : t('Escapada')) ?> · <?= e($s['duration']) ?></p>
          </div>
          <ul class="flex flex-wrap gap-2" aria-label="<?= e(t('Resum')) ?>">
            <li class="tag"><?= icon($s['transport_icon'], 'size-4') ?><?= e($s['transport']) ?></li>
            <?php if ($s['can_clone']): ?><li class="tag"><?= icon('refresh', 'size-4') ?><?= e(t('Es pot clonar')) ?></li><?php endif; ?>
          </ul>
          <div class="mt-auto">
            <p class="font-display text-2xl font-semibold"><?= e(format_eur((int) $s['total_cents'])) ?></p>
            <p class="text-xs text-ink-soft"><?= e($s['is_estimate'] ? t('Preu de referència de :family (estimat)', ['family' => $s['owner_name']]) : t('Preu de referència de :family', ['family' => $s['owner_name']])) ?></p>
          </div>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>

<section class="mt-12" aria-labelledby="nostres">
  <h2 id="nostres" class="section-title"><?= th('Compartides :em', ['em' => '<em>' . e(t('per nosaltres')) . '</em>']) ?></h2>
  <?php if ($outgoing === []): ?>
    <p class="mt-3 text-ink-soft"><?= e($isAdmin ? t('No heu compartit cap proposta. Es fa des del detall de cada proposta.') : t('No heu compartit cap proposta. Es fa des del detall de cada proposta (només els administradors de la família).')) ?></p>
  <?php else: ?>
    <ul class="mt-3 grid gap-2">
      <?php foreach ($outgoing as $o): ?>
        <li class="panel flex flex-wrap items-center justify-between gap-3 py-3">
          <span>
            <a href="/propostes/<?= e($o['proposal_id']) ?>#fil-<?= e($o['id']) ?>"><?= e($o['destination_name']) ?></a>
            <span class="text-sm text-ink-soft">· <?= e(t('amb :family', ['family' => $o['target_family_id'] === null ? t('totes les famílies') : $o['target_name']])) ?></span>
          </span>
          <?php if ($isAdmin): ?>
            <form method="post" action="/comparticions/<?= e($o['id']) ?>/revoca" x-data="confirmSubmit"
              data-message="<?= e(t('Vols deixar de compartir-la? L\'altra família hi perdrà l\'accés de seguida.')) ?>" @submit="confirm">
              <?= csrf_field() ?>
              <input type="hidden" name="back" value="/compartits">
              <button type="submit" class="btn-ghost text-sm"><?= icon('x', 'size-4') ?><?= e(t('Deixa de compartir')) ?><span class="sr-only"> <?= e($o['destination_name']) ?></span></button>
            </form>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
