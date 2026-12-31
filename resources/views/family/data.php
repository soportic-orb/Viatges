<?php
/** @var \App\Core\View $view */
/** @var string $familyName */
/** @var list<string> $membersDeleted */
/** @var int $keepDays */
$view->extends('layouts.app', ['title' => t('Dades de la família')]);
?>
<p class="kicker"><a href="/familia"><?= e(t('Família')) ?></a></p>
<h1 class="mt-1 text-4xl"><?= th('Dades de :em', ['em' => '<em>' . e($familyName) . '</em>']) ?></h1>

<section class="card mt-8 max-w-2xl p-6" aria-labelledby="exporta">
  <h2 id="exporta" class="text-2xl"><?= e(t('Exporta les dades')) ?></h2>
  <p class="mt-2 text-ink-soft"><?= e(t('Un fitxer ZIP amb totes les dades de la família en format JSON: membres, viatgers, preferències, calendari, propostes, vots, viatges fets, comparticions i el registre d\'accions. No inclou contrasenyes.')) ?></p>
  <form method="post" action="/familia/dades/exporta" data-no-busy class="mt-5 grid gap-4" novalidate>
    <?= csrf_field() ?>
    <?= $view->partial('components.field', ['name' => 'export_password', 'label' => t('Confirma amb la teva contrasenya'), 'type' => 'password', 'autocomplete' => 'current-password', 'required' => true]) ?>
    <div><button type="submit" class="btn-primary"><?= icon('arrow-down-right', 'size-4') ?><?= e(t('Descarrega el ZIP')) ?></button></div>
  </form>
</section>

<section class="mt-8 max-w-2xl rounded-card border-2 border-danger bg-surface p-6" aria-labelledby="esborra">
  <h2 id="esborra" class="text-2xl"><?= e(t('Esborra la família')) ?></h2>
  <p class="mt-2"><?= e(t('S\'esborraran ara mateix i per sempre totes les dades de :name. Abans, descarrega\'n una còpia si la vols conservar.', ['name' => $familyName])) ?></p>
  <ul class="mt-3 list-disc space-y-1 pl-5 text-ink-soft">
    <li><?= e(t('Les comparticions que heu enviat deixaran de ser visibles i els vostres comentaris s\'esborraran.')) ?></li>
    <li><?= e(t('Les propostes que altres famílies ja han adaptat a les seves dates es queden, però sense cap enllaç amb vosaltres.')) ?></li>
    <?php if ($membersDeleted !== []): ?>
      <li><?= e(t('També s\'esborraran els comptes que no són de cap altra família: :names.', ['names' => implode(', ', $membersDeleted)])) ?></li>
    <?php endif; ?>
    <li><?= e(t('Les còpies de seguretat de la plataforma conserven les dades fins a :days dies; després desapareixen.', ['days' => $keepDays])) ?></li>
  </ul>
  <form method="post" action="/familia/dades/esborra" class="mt-5 grid gap-4" novalidate>
    <?= csrf_field() ?>
    <?= $view->partial('components.field', ['name' => 'confirm_name', 'label' => t('Escriu el nom de la família (:name)', ['name' => $familyName]), 'autocomplete' => 'off', 'required' => true]) ?>
    <?= $view->partial('components.field', ['name' => 'delete_password', 'label' => t('Confirma amb la teva contrasenya'), 'type' => 'password', 'autocomplete' => 'current-password', 'required' => true]) ?>
    <div><button type="submit" class="btn-danger"><?= icon('trash', 'size-4') ?><?= e(t('Esborra la família definitivament')) ?></button></div>
  </form>
</section>
