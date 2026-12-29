<?php
use App\Core\Auth;
use App\Core\FamilyContext;
use App\Repositories\FamilyRepository;

$user = Auth::user();
$ctx = FamilyContext::current();
$families = $user !== null ? (new FamilyRepository())->familiesOf((int) $user['id']) : [];
$path = \App\Core\App::currentPath();
$isCurrent = static fn (string $href): bool => $href === '/' ? $path === '/' : ($path === $href || str_starts_with($path, $href . '/'));
$nav = $ctx !== null ? [
    ['/', t('Inici'), 'home'],
    ['/escapades', t('Escapades'), 'map-2'],
    ['/activitats', t('Activitats'), 'ticket'],
    ['/calendari', t('Calendari'), 'calendar'],
    ['/compartits', t('Compartits'), 'share'],
    ['/familia', t('Família'), 'users'],
] : [];
// Guardats i Reserves: a la barra d'escriptori només com a icona (al costat de la família); al menú mòbil, amb text.
$navMobile = $ctx !== null ? array_merge(array_slice($nav, 0, 3), [['/guardats', t('Guardats'), 'bookmark'], ['/reserves', t('Reserves'), 'luggage']], array_slice($nav, 3)) : [];
// Botons d'icona compactes: àrea de toc de 44 px però cercle visible petit.
$iconBtn = 'group inline-flex size-11 items-center justify-center rounded-full text-ink';
// Variant només d'escriptori: «hidden» i «inline-flex» a la vegada depenen de l'ordre del CSS (al mòbil es veien).
$iconBtnDesktop = 'group hidden size-11 items-center justify-center rounded-full text-ink xl:inline-flex';
$iconDot = 'inline-flex size-8 items-center justify-center rounded-full group-hover:bg-surface-alt group-aria-[current=page]:bg-surface-alt group-aria-[current=page]:text-accent-ink';
?>
<header class="border-b border-line bg-surface" x-data="mobileMenu">
  <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 sm:px-6 lg:px-8">
    <?= $view->partial('partials.logo') ?>
    <nav aria-label="<?= e(t('Navegació principal')) ?>" class="hidden items-center gap-0.5 xl:flex">
      <?php foreach ($nav as [$href, $label]): ?>
        <a href="<?= e($href) ?>" class="btn px-3 text-ink hover:bg-surface-alt aria-[current=page]:bg-surface-alt aria-[current=page]:text-accent-ink"<?= $isCurrent($href) ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
      <?php if (Auth::isSuperadmin()): ?>
        <a href="/admin" class="<?= $iconBtn ?>" aria-label="<?= e(t('Administració')) ?>" title="<?= e(t('Administració')) ?>"<?= $isCurrent('/admin') ? ' aria-current="page"' : '' ?>><span class="<?= $iconDot ?>"><?= icon('settings', 'size-4') ?></span></a>
      <?php endif; ?>
    </nav>
    <div class="flex items-center gap-1">
      <?php if ($ctx !== null): ?>
        <a href="/guardats" class="<?= $iconBtnDesktop ?>" aria-label="<?= e(t('Guardats')) ?>" title="<?= e(t('Guardats')) ?>"<?= $isCurrent('/guardats') ? ' aria-current="page"' : '' ?>><span class="<?= $iconDot ?>"><?= icon('bookmark', 'size-4') ?></span></a>
        <a href="/reserves" class="<?= $iconBtnDesktop ?>" aria-label="<?= e(t('Reserves')) ?>" title="<?= e(t('Reserves')) ?>"<?= $isCurrent('/reserves') ? ' aria-current="page"' : '' ?>><span class="<?= $iconDot ?>"><?= icon('luggage', 'size-4') ?></span></a>
        <div class="hidden items-center gap-1 rounded-2xl bg-surface-alt py-1 pl-4 pr-1 xl:flex">
          <?php if (count($families) > 1): ?>
            <form method="post" action="/familia/activa" class="flex items-center gap-1">
              <?= csrf_field() ?>
              <div class="flex flex-col leading-tight">
                <label for="familia-activa" class="sr-only"><?= e(t('Família activa')) ?></label>
                <select id="familia-activa" name="family_id" class="max-w-44 cursor-pointer border-0 bg-transparent p-0 pr-6 text-sm font-semibold text-ink">
                  <?php foreach ($families as $f): ?>
                    <option value="<?= e($f['id']) ?>"<?= $f['id'] === $ctx->familyId ? ' selected' : '' ?>><?= e($f['name']) ?></option>
                  <?php endforeach; ?>
                </select>
                <span class="text-xs text-ink-soft"><?= e((string) ($user['name'] ?? '')) ?></span>
              </div>
              <button type="submit" class="<?= $iconBtn ?>" aria-label="<?= e(t('Canvia de família')) ?>"><span class="<?= $iconDot ?> group-hover:bg-surface"><?= icon('refresh', 'size-4') ?></span></button>
            </form>
          <?php else: ?>
            <div class="flex min-h-11 flex-col justify-center pr-3 leading-tight">
              <span class="text-sm font-semibold text-ink"><?= e($ctx->familyName) ?></span>
              <span class="text-xs text-ink-soft"><?= e((string) ($user['name'] ?? '')) ?></span>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>
      <?= $view->partial('partials.language', ['compact' => true]) ?>
      <div x-data="themeToggle" data-label-dark="<?= e(t('Activa el mode clar')) ?>" data-label-light="<?= e(t('Activa el mode fosc')) ?>">
        <button type="button" class="<?= $iconBtn ?>" x-on:click="toggle" x-bind:aria-label="label" x-bind:aria-pressed="dark" aria-label="<?= e(t('Canvia el tema')) ?>">
          <span class="<?= $iconDot ?>"><span x-show="dark"><?= icon('sun', 'size-4') ?></span><span x-show="!dark"><?= icon('moon', 'size-4') ?></span></span>
        </button>
      </div>
      <?php if ($user !== null): ?>
        <div x-data="installApp" class="hidden xl:block">
          <button type="button" class="<?= $iconBtn ?>" x-show="available" x-cloak x-on:click="install" aria-label="<?= e(t('Instal·la l\'app')) ?>" title="<?= e(t('Instal·la l\'app')) ?>"><span class="<?= $iconDot ?>"><?= icon('device-mobile-down', 'size-4') ?></span></button>
        </div>
        <form method="post" action="/sortir" class="hidden xl:block">
          <?= csrf_field() ?>
          <button type="submit" class="<?= $iconBtn ?>" aria-label="<?= e(t('Tanca la sessió (:name)', ['name' => $user['name']])) ?>"><span class="<?= $iconDot ?>"><?= icon('logout', 'size-4') ?></span></button>
        </form>
        <button type="button" class="btn-ghost w-11 px-0 xl:hidden" x-on:click="toggle" x-bind:aria-expanded="open" aria-controls="menu-mobil" aria-label="<?= e(t('Menú')) ?>">
          <?= icon('menu-2') ?>
        </button>
      <?php endif; ?>
    </div>
  </div>
  <?php if ($user !== null): ?>
    <div id="menu-mobil" class="border-t border-line xl:hidden" x-show="open" x-cloak>
      <nav aria-label="<?= e(t('Navegació principal (mòbil)')) ?>" class="mx-auto max-w-7xl px-4 py-2">
        <ul class="flex flex-col">
          <?php foreach ($navMobile as [$href, $label, $ic]): ?>
            <li><a href="<?= e($href) ?>" class="flex min-h-11 items-center gap-3 text-ink no-underline aria-[current=page]:font-bold aria-[current=page]:text-accent-ink"<?= $isCurrent($href) ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><?= e($label) ?></a></li>
          <?php endforeach; ?>
          <?php if (Auth::isSuperadmin()): ?>
            <li><a href="/admin" class="flex min-h-11 items-center gap-3 text-ink no-underline"><?= icon('settings') ?><?= e(t('Administració')) ?></a></li>
          <?php endif; ?>
        </ul>
      </nav>
      <div class="mx-auto max-w-7xl space-y-3 border-t border-line px-4 py-3">
        <?php if ($ctx !== null && count($families) > 1): ?>
          <form method="post" action="/familia/activa" class="flex items-end gap-2">
            <?= csrf_field() ?>
            <div class="flex-1">
              <label for="familia-activa-mobil" class="field-label"><?= e(t('Família activa')) ?></label>
              <select id="familia-activa-mobil" name="family_id" class="field-select">
                <?php foreach ($families as $f): ?>
                  <option value="<?= e($f['id']) ?>"<?= $f['id'] === $ctx->familyId ? ' selected' : '' ?>><?= e($f['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <button type="submit" class="btn-ghost w-11 px-0" aria-label="<?= e(t('Canvia de família')) ?>"><?= icon('refresh') ?></button>
          </form>
        <?php endif; ?>
        <div x-data="installApp">
          <button type="button" class="btn-ghost w-full" x-show="available" x-cloak x-on:click="install"><?= icon('device-mobile-down', 'size-4') ?><?= e(t('Instal·la l\'app')) ?></button>
        </div>
        <form method="post" action="/sortir">
          <?= csrf_field() ?>
          <button type="submit" class="btn-ghost w-full"><?= icon('logout', 'size-4') ?><?= e(t('Tanca la sessió')) ?></button>
        </form>
      </div>
    </div>
  <?php endif; ?>
</header>
