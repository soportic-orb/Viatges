<footer class="mt-12 border-t border-line">
  <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-2 px-4 py-6 text-sm text-ink-soft sm:px-6 lg:px-8">
    <p><?= th('Desenvolupat per :soportic', ['soportic' => '<a href="https://www.soportic.es" class="font-semibold text-accent-ink underline underline-offset-2 hover:no-underline" rel="noopener">Soportic</a>']) ?></p>
    <p><?= e(t('Versió :version', ['version' => \App\Core\Version::current()])) ?></p>
  </div>
</footer>
