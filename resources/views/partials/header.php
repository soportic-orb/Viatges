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
    ['/guardats', t('Guardats'), 'bookmark'],
    ['/calendari', t('Calendari'), 'calendar'],
    ['/compartits', t('Compartits'), 'share'],
    ['/familia', t('Família'), 'users'],
] : [];
?>
<header class="border-b border-line bg-surface" x-data="mobileMenu">
  <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 sm:px-6 lg:px-8">
    <a href="/" class="flex min-h-11 items-center gap-2 font-display text-xl font-semibold text-ink no-underline">
      <span class="size-2.5 rounded-full bg-blue" aria-hidden="true"></span>
      Viatges
    </a>
    <nav aria-label="<?= e(t('Navegació principal')) ?>" class="hidden items-center gap-1 lg:flex">
      <?php foreach ($nav as [$href, $label]): ?>
        <a href="<?= e($href) ?>" class="btn text-ink hover:bg-surface-alt aria-[current=page]:bg-surface-alt aria-[current=page]:text-accent-ink"<?= $isCurrent($href) ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
      <?php if (Auth::isSuperadmin()): ?>
        <a href="/admin" class="btn text-ink hover:bg-surface-alt"><?= e(t('Administració')) ?></a>
      <?php endif; ?>
    </nav>
    <div class="flex items-center gap-2">
      <?php if ($ctx !== null && count($families) > 1): ?>
        <form method="post" action="/familia/activa" class="hidden items-center gap-2 xl:flex">
          <?= csrf_field() ?>
          <label for="familia-activa" class="sr-only"><?= e(t('Família activa')) ?></label>
          <select id="familia-activa" name="family_id" class="field-select min-w-40">
            <?php foreach ($families as $f): ?>
              <option value="<?= e($f['id']) ?>"<?= $f['id'] === $ctx->familyId ? ' selected' : '' ?>><?= e($f['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="btn-ghost"><?= e(t('Canvia')) ?></button>
        </form>
      <?php elseif ($ctx !== null): ?>
        <span class="hidden text-sm font-semibold text-ink-soft xl:inline"><?= e($ctx->familyName) ?></span>
      <?php endif; ?>
      <?= $view->partial('partials.language', ['class' => 'flex lg:hidden xl:flex']) ?>
      <div x-data="themeToggle" data-label-dark="<?= e(t('Activa el mode clar')) ?>" data-label-light="<?= e(t('Activa el mode fosc')) ?>">
        <button type="button" class="btn-ghost w-11 px-0" x-on:click="toggle" x-bind:aria-label="label" x-bind:aria-pressed="dark" aria-label="<?= e(t('Canvia el tema')) ?>">
          <span x-show="dark"><?= icon('sun') ?></span>
          <span x-show="!dark"><?= icon('moon') ?></span>
        </button>
      </div>
      <?php if ($user !== null): ?>
        <form method="post" action="/sortir" class="hidden lg:block">
          <?= csrf_field() ?>
          <button type="submit" class="btn-ghost w-11 px-0" aria-label="<?= e(t('Tanca la sessió (:name)', ['name' => $user['name']])) ?>"><?= icon('logout') ?></button>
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
          <?php foreach ($nav as [$href, $label, $ic]): ?>
            <li><a href="<?= e($href) ?>" class="flex min-h-11 items-center gap-3 text-ink no-underline aria-[current=page]:font-bold aria-[current=page]:text-accent-ink"<?= $isCurrent($href) ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><?= e($label) ?></a></li>
          <?php endforeach; ?>
          <?php if (Auth::isSuperadmin()): ?>
            <li><a href="/admin" class="flex min-h-11 items-center gap-3 text-ink no-underline"><?= icon('settings') ?><?= e(t('Administració')) ?></a></li>
          <?php endif; ?>
        </ul>
      </nav>
      <div class="mx-auto max-w-7xl space-y-3 border-t border-line px-4 py-3">
        <div class="flex items-center justify-between gap-3"><span class="text-sm font-semibold"><?= e(t('Idioma')) ?></span><?= $view->partial('partials.language') ?></div>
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
            <button type="submit" class="btn-ghost"><?= e(t('Canvia')) ?></button>
          </form>
        <?php endif; ?>
        <form method="post" action="/sortir">
          <?= csrf_field() ?>
          <button type="submit" class="btn-ghost w-full"><?= icon('logout', 'size-4') ?><?= e(t('Tanca la sessió')) ?></button>
        </form>
      </div>
    </div>
  <?php endif; ?>
</header>
