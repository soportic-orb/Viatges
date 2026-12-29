<?php
/** @var \App\Core\View $view */
/** @var list<array<string, mixed>> $upcoming */
/** @var list<array<string, mixed>> $past */
$view->extends('layouts.app', ['title' => t('Reserves')]);
$row = static function (array $b) use ($view): string {
    $icon = $b['kind'] === 'flight' ? 'plane' : 'bed';
    $dates = format_date((string) $b['starts_on'], false) . ($b['ends_on'] !== null && $b['ends_on'] !== $b['starts_on'] ? ' – ' . format_date((string) $b['ends_on'], false) : '');
    return '<li class="panel"><a href="/reserves/' . (int) $b['id'] . '" class="flex flex-wrap items-start justify-between gap-3 no-underline">'
        . '<div class="flex min-w-0 items-start gap-3"><span class="mt-1 text-accent-ink">' . icon($icon) . '</span><div class="min-w-0">'
        . '<p class="kicker">' . e($b['kind'] === 'flight' ? t('Vol') : t('Hotel')) . ' · ' . e($dates) . '</p>'
        . '<h3 class="mt-1 text-lg font-semibold text-ink">' . e((string) $b['title']) . '</h3>'
        . '<div class="mt-2">' . $view->partial('bookings._status', ['status' => (string) $b['status']]) . '</div></div></div>'
        . '<p class="font-display text-2xl font-semibold text-ink">' . e(format_eur((int) $b['amount_cents'], true)) . '</p></a></li>';
};
?>
<p class="kicker"><?= e(t('Seguiment')) ?></p>
<h1 class="mt-2 text-4xl"><?= e(t('Reserves')) ?></h1>
<p class="mt-2 max-w-2xl text-ink-soft"><?= e(t('Els hotels i vols que la família ha reservat des de Viatges. El pagament el fa Nuitee, que és qui us cobra.')) ?></p>

<section class="mt-8" aria-labelledby="reserves-properes">
  <h2 id="reserves-properes" class="section-title"><?= e(t('Properes')) ?></h2>
  <?php if ($upcoming === []): ?>
    <div class="panel mt-4">
      <p><?= e(t('No hi ha cap reserva per als propers viatges. Podeu reservar l\'hotel i els vols des de cada proposta.')) ?></p>
      <a href="/" class="btn-primary mt-4"><?= icon('home', 'size-4') ?><?= e(t('Mira les propostes del tauler')) ?></a>
    </div>
  <?php else: ?>
    <ul class="mt-4 grid gap-4"><?php foreach ($upcoming as $b): ?><?= $row($b) ?><?php endforeach; ?></ul>
  <?php endif; ?>
</section>

<?php if ($past !== []): ?>
  <section class="mt-10" aria-labelledby="reserves-passades">
    <h2 id="reserves-passades" class="section-title"><?= e(t('Historial')) ?></h2>
    <ul class="mt-4 grid gap-4"><?php foreach ($past as $b): ?><?= $row($b) ?><?php endforeach; ?></ul>
  </section>
<?php endif; ?>
