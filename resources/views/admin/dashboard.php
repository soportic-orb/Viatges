<?php
/** @var \App\Core\View $view */
/** @var array<string, int> $stats */
/** @var array{ok: bool, version: string, checks: array<string, array{ok: bool, detail: string}>, warnings: list<string>} $health */
/** @var array<string, mixed>|null $refresh Estat del refet de propostes (només comptadors) */
/** @var array{0: int, 1: int} $refreshHours */
$view->extends('admin.layout', ['title' => t('Administració')]);
$cards = [['families', t('Famílies actives'), '/admin/families'], ['users', t('Usuaris actius'), '/admin/usuaris'], ['invitations', t('Invitacions pendents'), '/admin/invitacions'], ['jobs', t('Feines en cua'), '/admin/actualitzacions']];
?>
<h1 class="text-4xl"><?= th('Resum del :em', ['em' => '<em>' . e(t('sistema')) . '</em>']) ?></h1>
<ul class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
  <?php foreach ($cards as [$key, $label, $href]): ?>
    <li><a href="<?= e($href) ?>" class="card block p-5 text-ink no-underline hover:bg-surface-alt">
      <p class="text-sm text-ink-soft"><?= e($label) ?></p>
      <p class="mt-1 font-display text-3xl font-semibold"><?= e($stats[$key]) ?></p>
    </a></li>
  <?php endforeach; ?>
</ul>
<section class="card mt-8 p-5" aria-labelledby="refer-propostes">
  <?php [$fromH, $toH] = $refreshHours; $hours = ['from' => sprintf('%02d:00', $fromH), 'to' => sprintf('%02d:00', $toH)]; ?>
  <h2 id="refer-propostes" class="text-2xl"><?= e(t('Refer les propostes')) ?></h2>
  <p class="mt-2 max-w-3xl text-ink-soft"><?= e(t('Torna a calcular les propostes de totes les famílies per a les dates que encara no han arribat, amb el motor actual. Les propostes noves se substitueixen; les guardades i les de «Genial, ho farem!» es recalculen amb la mateixa destinació i conserven els vots, les comparticions i la vigilància de preu. Es fa de nit, entre les :from i les :to h, com a molt :n execucions per nit, i s\'atura si s\'esgota el pressupost de Claude.', $hours + ['n' => $refresh['per_night'] ?? \App\Services\Engine\ProposalRefresh::perNight()])) ?></p>
  <p class="mt-2 max-w-3xl text-ink-soft"><?= e(t('Abans de refer-les, Claude Haiku mira si cada proposta nova o guardada encara té sentit en l\'època del viatge (p. ex. una platja al gener). Les que són fora de temporada s\'esborren amb els seus vots i comparticions. Les de «Genial, ho farem!» es mantenen sempre.')) ?></p>
  <?php if ($refresh !== null && $refresh['active']): ?>
    <dl class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5" aria-live="polite">
      <div class="rounded-2xl border border-line px-4 py-3"><dt class="text-sm text-ink-soft"><?= e(t('Demanat')) ?></dt><dd class="font-semibold"><?= e(format_datetime((string) $refresh['requested_at'])) ?></dd></div>
      <div class="rounded-2xl border border-line px-4 py-3"><dt class="text-sm text-ink-soft"><?= e(t('Períodes refets')) ?></dt><dd class="font-semibold"><?= e(t(':done fets · :pending pendents', ['done' => $refresh['windows_done'], 'pending' => $refresh['pending_windows']])) ?></dd></div>
      <div class="rounded-2xl border border-line px-4 py-3"><dt class="text-sm text-ink-soft"><?= e(t('Guardades recalculades')) ?></dt><dd class="font-semibold"><?= e(t(':done fetes · :pending pendents', ['done' => $refresh['proposals_done'], 'pending' => $refresh['pending_proposals']])) ?></dd></div>
      <div class="rounded-2xl border border-line px-4 py-3"><dt class="text-sm text-ink-soft"><?= e(t('Fora de temporada')) ?></dt><dd class="font-semibold"><?= e(tn(':n esborrada', ':n esborrades', (int) $refresh['removed'])) ?></dd></div>
      <div class="rounded-2xl border border-line px-4 py-3"><dt class="text-sm text-ink-soft"><?= e(t('Aquesta nit')) ?></dt><dd class="font-semibold"><?= e(t(':n de :max execucions', ['n' => $refresh['night_started'], 'max' => $refresh['per_night']])) ?></dd></div>
    </dl>
    <?php if ($refresh['stopped'] === 'budget'): ?>
      <p class="mt-3 flex gap-2 text-sm text-danger"><?= icon('alert-triangle', 'size-4 shrink-0') ?><?= e(t('Aturat: s\'ha esgotat el pressupost de Claude d\'aquest mes. Continuarà quan n\'hi torni a haver.')) ?></p>
    <?php elseif ($refresh['stopped'] === 'night_limit'): ?>
      <p class="mt-3 flex gap-2 text-sm text-ink-soft"><?= icon('info-circle', 'size-4 shrink-0') ?><?= e(t('S\'ha arribat al màxim d\'aquesta nit. Continuarà la nit vinent.')) ?></p>
    <?php endif; ?>
    <form method="post" action="/admin/propostes/refer/atura" class="mt-4">
      <?= csrf_field() ?>
      <button type="submit" class="btn-ghost"><?= icon('x', 'size-4') ?><?= e(t('Atura el refet')) ?></button>
    </form>
  <?php else: ?>
    <?php if ($refresh !== null && !empty($refresh['finished_at'])): ?>
      <p class="mt-3 text-sm text-ink-soft"><?= e(t('Últim refet acabat el :date: :windows períodes i :proposals propostes guardades.', ['date' => format_datetime((string) $refresh['finished_at']), 'windows' => $refresh['windows_done'], 'proposals' => $refresh['proposals_done']])) ?>
        <?= e(tn(':n proposta fora de temporada esborrada.', ':n propostes fora de temporada esborrades.', (int) $refresh['removed'])) ?></p>
    <?php elseif ($refresh !== null && !empty($refresh['cancelled_at'])): ?>
      <p class="mt-3 text-sm text-ink-soft"><?= e(t('L\'últim refet es va aturar el :date.', ['date' => format_datetime((string) $refresh['cancelled_at'])])) ?></p>
    <?php endif; ?>
    <form method="post" action="/admin/propostes/refer" class="mt-4">
      <?= csrf_field() ?>
      <button type="submit" class="btn-primary"><?= icon('refresh', 'size-4') ?><?= e(t('Refés totes les propostes aquesta nit')) ?></button>
    </form>
  <?php endif; ?>
</section>
<section class="mt-10" aria-labelledby="salut">
  <?php $checkNames = ['php' => 'PHP', 'extensions' => t('Extensions'), 'database' => t('Base de dades'), 'migrations' => t('Migracions'),
      'storage' => t('Emmagatzematge'), 'assets' => t('Recursos'), 'dependencies' => t('Dependències')]; ?>
  <h2 id="salut" class="text-2xl"><?= e(t('Estat · versió :version', ['version' => $health['version']])) ?></h2>
  <ul class="mt-4 grid gap-2 sm:grid-cols-2">
    <?php foreach ($health['checks'] as $name => $check): ?>
      <li class="flex items-center gap-3 rounded-2xl border border-line bg-surface px-4 py-3">
        <span class="<?= $check['ok'] ? 'text-accent-ink' : 'text-danger' ?>"><?= icon($check['ok'] ? 'check' : 'alert-triangle', 'size-5', $check['ok'] ? t('Correcte') : t('Error')) ?></span>
        <span class="font-semibold"><?= e($checkNames[$name] ?? $name) ?></span>
        <span class="text-sm text-ink-soft"><?= e($check['detail']) ?></span>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php foreach ($health['warnings'] as $w): ?>
    <p class="mt-3 flex gap-2 text-sm text-ink-soft"><?= icon('info-circle', 'size-4 shrink-0') ?><?= e($w) ?></p>
  <?php endforeach; ?>
</section>
