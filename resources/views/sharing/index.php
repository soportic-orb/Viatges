<?php
/** @var \App\Core\View $view */
/** @var list<array<string, mixed>> $incoming */
/** @var list<array<string, mixed>> $outgoing */
/** @var bool $isAdmin */
$view->extends('layouts.app', ['title' => 'Compartits']);
?>
<p class="kicker">Compartits</p>
<h1 class="mt-2 text-4xl">Compartits <em>amb nosaltres</em></h1>
<p class="mt-2 max-w-2xl text-ink-soft">Propostes que altres famílies us han compartit. Podeu veure-les, comentar-les i, si ho permeten, clonar-les per recalcular-les amb les vostres dades.</p>

<?php if ($incoming === []): ?>
  <p class="panel mt-6">Encara no us han compartit cap proposta.</p>
<?php else: ?>
  <ul class="mt-6 grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
    <?php foreach ($incoming as $s): ?>
      <li class="card<?= $s['kind'] === 'getaway' ? ' card-getaway' : '' ?> flex flex-col">
        <?= $view->partial('components.photo', ['photo' => $s['photo'], 'name' => $s['name'], 'class' => 'aspect-[16/10]']) ?>
        <div class="flex flex-1 flex-col gap-3 p-5">
          <div>
            <p class="kicker">De <?= e($s['owner_name']) ?><?= $s['to_all'] ? ' · per a totes les famílies' : '' ?></p>
            <h2 class="mt-1 font-display text-xl font-semibold"><a href="/compartits/<?= e($s['share_id']) ?>" class="text-ink"><?= e($s['name']) ?></a></h2>
            <p class="text-sm text-ink-soft"><?= e($s['kind'] === 'trip' ? 'Viatge' : 'Escapada') ?> · <?= e($s['duration']) ?></p>
          </div>
          <ul class="flex flex-wrap gap-2" aria-label="Resum">
            <li class="tag"><?= icon($s['transport_icon'], 'size-4') ?><?= e($s['transport']) ?></li>
            <?php if ($s['can_clone']): ?><li class="tag"><?= icon('refresh', 'size-4') ?>Es pot clonar</li><?php endif; ?>
          </ul>
          <div class="mt-auto">
            <p class="font-display text-2xl font-semibold"><?= e(format_eur((int) $s['total_cents'])) ?></p>
            <p class="text-xs text-ink-soft">Preu de referència de <?= e($s['owner_name']) ?><?= $s['is_estimate'] ? ' (estimat)' : '' ?></p>
          </div>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>

<section class="mt-12" aria-labelledby="nostres">
  <h2 id="nostres" class="section-title">Compartides <em>per nosaltres</em></h2>
  <?php if ($outgoing === []): ?>
    <p class="mt-3 text-ink-soft">No heu compartit cap proposta. Es fa des del detall de cada proposta<?= $isAdmin ? '' : ' (només els administradors de la família)' ?>.</p>
  <?php else: ?>
    <ul class="mt-3 grid gap-2">
      <?php foreach ($outgoing as $o): ?>
        <li class="panel flex flex-wrap items-center justify-between gap-3 py-3">
          <span>
            <a href="/propostes/<?= e($o['proposal_id']) ?>#fil-<?= e($o['id']) ?>"><?= e($o['destination_name']) ?></a>
            <span class="text-sm text-ink-soft">· amb <?= e($o['target_family_id'] === null ? 'totes les famílies' : $o['target_name']) ?></span>
          </span>
          <?php if ($isAdmin): ?>
            <form method="post" action="/comparticions/<?= e($o['id']) ?>/revoca" x-data="confirmSubmit"
              data-message="Vols deixar de compartir-la? L'altra família hi perdrà l'accés de seguida." @submit="confirm">
              <?= csrf_field() ?>
              <input type="hidden" name="back" value="/compartits">
              <button type="submit" class="btn-ghost text-sm"><?= icon('x', 'size-4') ?>Deixa de compartir<span class="sr-only"> <?= e($o['destination_name']) ?></span></button>
            </form>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
