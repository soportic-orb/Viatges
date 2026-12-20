<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed> $family */
/** @var bool $isAdmin */
/** @var int $currentUserId */
/** @var list<array<string, mixed>> $members */
/** @var list<array<string, mixed>> $invitations */
/** @var list<array<string, mixed>> $travelers */
/** @var list<array<string, mixed>> $vehicles */
/** @var array<string, mixed> $prefs */
$view->extends('layouts.app', ['title' => t('La meva família')]);
$catalogKeys = ['transport_modes', 'trip_types', 'lodging_types', 'getaway_scope', 'transport_kinds', 'fuel_types'];
$catalog = array_combine($catalogKeys, array_map(static fn (string $k): array => catalog($k), $catalogKeys));
$labels = static fn (array $keys, string $cat): string => implode(', ', array_map(static fn ($k): string => (string) ($catalog[$cat][$k] ?? $k), $keys));
$months = array_map(static fn (string $m): string => t($m), ['gener', 'febrer', 'març', 'abril', 'maig', 'juny', 'juliol', 'agost', 'setembre', 'octubre', 'novembre', 'desembre']);
?>
<p class="kicker"><?= e(t('Família')) ?></p>
<h1 class="mt-2 text-4xl"><?= e($family['name']) ?></h1>
<?php if (!$isAdmin): ?>
  <p class="mt-2 text-ink-soft"><?= e(t('Només els administradors de la família poden canviar aquesta configuració.')) ?></p>
<?php endif; ?>

<section class="mt-10" aria-labelledby="viatgers">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <h2 id="viatgers" class="section-title"><?= e(t('Qui viatja')) ?></h2>
    <?php if ($isAdmin): ?><a href="/familia/viatgers/nou" class="btn-ghost"><?= icon('plus', 'size-4') ?><?= e(t('Afegeix un viatger')) ?></a><?php endif; ?>
  </div>
  <?php if ($travelers === []): ?>
    <p class="mt-4 text-ink-soft"><?= e(t('Encara no hi ha cap viatger. Afegiu els adults i els infants que viatgen habitualment: les propostes es calculen amb les seves edats.')) ?></p>
  <?php else: ?>
    <ul class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
      <?php foreach ($travelers as $t): ?>
        <li class="panel flex items-start justify-between gap-3">
          <div class="flex items-start gap-3">
            <span class="mt-0.5 text-accent-ink"><?= icon($t['kind'] === 'child' ? 'baby-carriage' : 'user') ?></span>
            <div>
              <p class="font-semibold"><?= e($t['display_name']) ?></p>
              <p class="text-sm text-ink-soft">
                <?php if ($t['kind'] === 'child'): ?>
                  <?= e(tn(':n any · nascut/da el :month de :year', ':n anys · nascut/da el :month de :year', (int) $t['age'], ['month' => $months[(int) $t['birth_month'] - 1], 'year' => $t['birth_year']])) ?>
                <?php else: ?>
                  <?= e($t['user_id'] !== null ? t('Adult · amb compte') : t('Adult')) ?>
                <?php endif; ?>
              </p>
            </div>
          </div>
          <?php if ($isAdmin): ?>
            <a href="/familia/viatgers/<?= e($t['id']) ?>/edita" class="btn-ghost w-11 shrink-0 px-0" aria-label="<?= e(t('Edita :name', ['name' => $t['display_name']])) ?>"><?= icon('pencil', 'size-4') ?></a>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>

<section class="mt-12" aria-labelledby="preferencies">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <h2 id="preferencies" class="section-title"><?= e(t('Preferències')) ?></h2>
    <?php if ($isAdmin): ?><a href="/familia/preferencies" class="btn-ghost"><?= icon('settings', 'size-4') ?><?= e(t('Edita les preferències')) ?></a><?php endif; ?>
  </div>
  <?php if ($prefs['is_default']): ?>
    <p class="mt-2 text-sm text-ink-soft"><?= e(t('Encara són els valors per defecte.')) ?></p>
  <?php endif; ?>
  <dl class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
    <div class="panel"><dt class="text-sm text-ink-soft"><?= e(t('Sortida')) ?></dt><dd class="mt-1 font-semibold"><?= e(implode(', ', array_filter([implode(', ', $prefs['origin_airports']), $prefs['origin_station'], $prefs['origin_place']]))) ?: '—' ?></dd></div>
    <div class="panel"><dt class="text-sm text-ink-soft"><?= e(t('Pressupost')) ?></dt><dd class="mt-1 font-semibold"><?= e(t(':night per nit · :getaway per escapada', ['night' => format_eur((int) $prefs['budget_per_night_cents']), 'getaway' => format_eur((int) $prefs['getaway_max_cents'])])) ?></dd></div>
    <div class="panel"><dt class="text-sm text-ink-soft"><?= e(t('Transports')) ?></dt><dd class="mt-1 font-semibold"><?= e($labels($prefs['transport_modes'], 'transport_modes')) ?: '—' ?></dd></div>
    <div class="panel"><dt class="text-sm text-ink-soft"><?= e(t('Tipus de viatge')) ?></dt><dd class="mt-1 font-semibold"><?= e($labels($prefs['trip_types'], 'trip_types')) ?: e(t('Qualsevol')) ?></dd></div>
    <div class="panel"><dt class="text-sm text-ink-soft"><?= e(t('Allotjament')) ?></dt><dd class="mt-1 font-semibold"><?= e($labels($prefs['lodging_types'], 'lodging_types')) ?: e(t('Qualsevol')) ?></dd></div>
    <div class="panel"><dt class="text-sm text-ink-soft"><?= e(t('Escapades')) ?></dt><dd class="mt-1 font-semibold"><?= e($labels($prefs['getaway_scope'], 'getaway_scope')) ?: '—' ?></dd></div>
  </dl>
</section>

<section class="mt-12" aria-labelledby="vehicles">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <h2 id="vehicles" class="section-title"><?= e(t('Vehicles propis')) ?></h2>
    <?php if ($isAdmin): ?><a href="/familia/transport/nou" class="btn-ghost"><?= icon('plus', 'size-4') ?><?= e(t('Afegeix un vehicle')) ?></a><?php endif; ?>
  </div>
  <?php if ($vehicles === []): ?>
    <p class="mt-4 text-ink-soft"><?= e(t('Si viatgeu amb cotxe o autocaravana, afegiu-ne el consum per calcular el cost del trajecte.')) ?></p>
  <?php else: ?>
    <ul class="mt-4 grid gap-3 sm:grid-cols-2">
      <?php foreach ($vehicles as $v): ?>
        <li class="panel flex items-start justify-between gap-3">
          <div class="flex items-start gap-3">
            <span class="mt-0.5 text-accent-ink"><?= icon($v['kind'] === 'campervan' ? 'caravan' : 'car') ?></span>
            <div>
              <p class="font-semibold"><?= e($v['name']) ?></p>
              <p class="text-sm text-ink-soft">
                <?= e($catalog['transport_kinds'][$v['kind']] ?? $v['kind']) ?> · <?= e(str_replace('.', ',', (string) (float) $v['consumption_l_100km'])) ?> <?= e(t('l/100 km')) ?> · <?= e($catalog['fuel_types'][$v['fuel_type']] ?? $v['fuel_type']) ?><?= (int) $v['avoid_tolls'] === 1 ? ' · ' . e(t('evita peatges')) : '' ?>
              </p>
            </div>
          </div>
          <?php if ($isAdmin): ?>
            <a href="/familia/transport/<?= e($v['id']) ?>/edita" class="btn-ghost w-11 shrink-0 px-0" aria-label="<?= e(t('Edita :name', ['name' => $v['name']])) ?>"><?= icon('pencil', 'size-4') ?></a>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>

<section class="mt-12" aria-labelledby="membres">
  <h2 id="membres" class="section-title"><?= e(t('Membres amb compte')) ?></h2>
  <p class="mt-1 text-sm text-ink-soft"><?= e(t('Els adults amb compte poden consultar propostes, votar i editar el calendari.')) ?></p>
  <ul class="mt-4 grid gap-3 sm:grid-cols-2">
    <?php foreach ($members as $m): ?>
      <li class="panel">
        <div class="flex items-start justify-between gap-3">
          <div>
            <p class="font-semibold"><?= e($m['name']) ?><?= (int) $m['id'] === $currentUserId ? ' <span class="text-ink-soft font-normal">(' . e(t('tu')) . ')</span>' : '' ?></p>
            <p class="text-sm text-ink-soft"><?= e($m['email']) ?></p>
          </div>
          <span class="tag"><?= e($m['role'] === 'family_admin' ? t('Administrador/a') : t('Membre')) ?></span>
        </div>
        <?php if ($isAdmin): ?>
          <div class="mt-3 flex flex-wrap gap-2">
            <form method="post" action="/familia/membres/<?= e($m['id']) ?>/rol">
              <?= csrf_field() ?>
              <input type="hidden" name="role" value="<?= $m['role'] === 'family_admin' ? 'member' : 'family_admin' ?>">
              <button type="submit" class="btn-ghost text-sm"><?= e($m['role'] === 'family_admin' ? t('Fes-lo membre') : t('Fes-lo administrador')) ?></button>
            </form>
            <form method="post" action="/familia/membres/<?= e($m['id']) ?>/baixa" x-data="confirmSubmit" data-message="<?= e((int) $m['id'] === $currentUserId ? t('Segur que vols deixar la família?') : t('Segur que vols donar de baixa :name?', ['name' => $m['name']])) ?>" x-on:submit="confirm">
              <?= csrf_field() ?>
              <button type="submit" class="btn-ghost text-sm"><?= e((int) $m['id'] === $currentUserId ? t('Deixa la família') : t('Dona de baixa')) ?></button>
            </form>
          </div>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>

  <?php if ($isAdmin): ?>
    <?php if ($invitations !== []): ?>
      <h3 class="mt-8 text-xl"><?= e(t('Invitacions pendents')) ?></h3>
      <ul class="mt-3 grid gap-2">
        <?php foreach ($invitations as $inv): ?>
          <li class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line bg-surface px-4 py-2">
            <span><?= e($inv['email']) ?> <span class="text-sm text-ink-soft">· <?= e(t(':role · caduca el :date', ['role' => $inv['role'] === 'family_admin' ? t('administrador/a') : t('membre'), 'date' => format_datetime((string) $inv['expires_at'])])) ?></span></span>
            <form method="post" action="/familia/invitacions/<?= e($inv['id']) ?>/revoca">
              <?= csrf_field() ?>
              <button type="submit" class="btn-ghost text-sm"><?= e(t('Revoca')) ?></button>
            </form>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <form method="post" action="/familia/membres" class="panel mt-8 grid max-w-2xl gap-4 sm:grid-cols-[1fr_auto] sm:items-end" novalidate>
      <?= csrf_field() ?>
      <div class="sm:col-span-2">
        <h3 class="text-xl"><?= e(t('Convida un adult')) ?></h3>
        <p class="mt-1 text-sm text-ink-soft"><?= e(t('Rebrà un enllaç d\'un sol ús, vàlid durant 72 hores, per crear el seu compte o unir-se amb el que ja té.')) ?></p>
      </div>
      <?= $view->partial('components.field', ['name' => 'email', 'label' => t('Correu'), 'type' => 'email', 'autocomplete' => 'off', 'required' => true]) ?>
      <?= $view->partial('components.select', ['name' => 'role', 'label' => t('Rol'), 'options' => ['member' => t('Membre'), 'family_admin' => t('Administrador/a')], 'value' => old('role', 'member')]) ?>
      <div class="sm:col-span-2"><button type="submit" class="btn-primary"><?= icon('mail', 'size-4') ?><?= e(t('Envia la invitació')) ?></button></div>
    </form>
  <?php endif; ?>
</section>

<?php if ($isAdmin): ?>
  <section class="mt-12" aria-labelledby="dades">
    <h2 id="dades" class="section-title"><?= e(t('Dades de la família')) ?></h2>
    <p class="mt-2 max-w-2xl text-ink-soft"><?= e(t('Descarrega una còpia de totes les dades de la família o esborra-les definitivament.')) ?></p>
    <a href="/familia/dades" class="btn-ghost mt-4"><?= icon('database', 'size-4') ?><?= e(t('Exporta o esborra les dades')) ?></a>
  </section>
<?php endif; ?>
