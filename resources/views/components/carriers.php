<?php
/**
 * Logotips de les companyies aèries d'una oferta (0.19.0). El logotip ve de Nuitee; si no n'hi ha (o el
 * servidor no és dels permesos), es mostra el codi IATA de la companyia en una insígnia.
 *
 * @var array<string, mixed> $offer Oferta de vol (`carriers` des de 0.19.0; les anteriors, a partir dels trams)
 * @var string|null $size Classe de mida (per defecte, size-10)
 */
$size ??= 'size-10';
$carriers = (array) ($offer['carriers'] ?? []);
if ($carriers === []) {
    foreach (array_merge((array) ($offer['legs'] ?? []), (array) ($offer['return_legs'] ?? [])) as $l) {
        $name = (string) ($l['airline'] ?? '');
        if ($name !== '' && !isset($carriers[$name])) {
            $carriers[$name] = ['code' => (string) ($l['airline_code'] ?? ''), 'name' => $name, 'logo' => $l['logo'] ?? null];
        }
    }
    $carriers = array_values($carriers);
}
if ($carriers === [] && ($name = (string) ($offer['airline'] ?? '')) !== '') {
    // Ofertes anteriors a 0.19.0: el codi IATA surt del número de vol (p. ex. «VY 8460»).
    $number = (string) ($offer['legs'][0]['flight_number'] ?? '');
    $carriers = [['code' => preg_match('/^([A-Z0-9]{2})\s?\d/', $number, $m) ? $m[1] : '', 'name' => $name, 'logo' => null]];
}
?>
<?php if ($carriers !== []): ?>
  <span class="flex shrink-0 items-center -space-x-2">
    <?php foreach (array_slice($carriers, 0, 3) as $c): $logo = provider_image($c['logo'] ?? null); $name = (string) ($c['name'] ?? ''); ?>
      <?php if ($logo !== null): ?>
        <img src="<?= e($logo) ?>" alt="<?= e($name) ?>" title="<?= e($name) ?>" class="carrier-logo <?= e($size) ?>" loading="lazy" decoding="async" referrerpolicy="no-referrer" width="40" height="40">
      <?php else: ?>
        <span class="carrier-badge <?= e($size) ?>" title="<?= e($name) ?>"><span aria-hidden="true"><?= e(substr((string) ($c['code'] ?? '') ?: mb_substr($name, 0, 2), 0, 3)) ?></span><span class="sr-only"><?= e($name) ?></span></span>
      <?php endif; ?>
    <?php endforeach; ?>
  </span>
<?php endif; ?>
