<header class="border-b border-line bg-surface" x-data="mobileMenu">
  <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 sm:px-6 lg:px-8">
    <a href="/" class="flex min-h-11 items-center gap-2 font-display text-xl font-semibold text-ink no-underline">
      <span class="size-2.5 rounded-full bg-blue" aria-hidden="true"></span>
      Viatges
    </a>
    <nav aria-label="Navegació principal" class="hidden items-center gap-1 md:flex">
      <a href="/" class="btn text-ink hover:bg-surface-alt">Propostes</a>
      <a href="/" class="btn text-ink hover:bg-surface-alt">Escapades</a>
      <a href="/" class="btn text-ink hover:bg-surface-alt">Calendari</a>
      <a href="/" class="btn text-ink hover:bg-surface-alt">Guardats</a>
    </nav>
    <div class="flex items-center gap-2">
      <div x-data="themeToggle">
        <button type="button" class="btn-ghost w-11 px-0" x-on:click="toggle" x-bind:aria-label="label" x-bind:aria-pressed="dark" aria-label="Canvia el tema">
          <span x-show="dark"><?= icon('sun') ?></span>
          <span x-show="!dark"><?= icon('moon') ?></span>
        </button>
      </div>
      <button type="button" class="btn-ghost w-11 px-0 md:hidden" x-on:click="toggle" x-bind:aria-expanded="open" aria-controls="menu-mobil" aria-label="Menú">
        <?= icon('menu-2') ?>
      </button>
    </div>
  </div>
  <nav id="menu-mobil" aria-label="Navegació principal (mòbil)" class="border-t border-line md:hidden" x-show="open" x-cloak>
    <ul class="mx-auto flex max-w-7xl flex-col px-4 py-2">
      <li><a href="/" class="flex min-h-11 items-center text-ink no-underline">Propostes</a></li>
      <li><a href="/" class="flex min-h-11 items-center text-ink no-underline">Escapades</a></li>
      <li><a href="/" class="flex min-h-11 items-center text-ink no-underline">Calendari</a></li>
      <li><a href="/" class="flex min-h-11 items-center text-ink no-underline">Guardats</a></li>
    </ul>
  </nav>
</header>
