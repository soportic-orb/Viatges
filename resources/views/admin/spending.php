<?php
/** @var \App\Core\View $view */
/** @var list<array<string, mixed>> $services */
/** @var int $total */
/** @var int $forecast */
/** @var int|null $budgetTotal */
/** @var float $rate */
/** @var list<array{family_id: int|null, name: string|null, spent: int}> $families */
/** @var list<array{month: string, spent: int}> $history */
use App\Services\Quota\SpendingService;

$view->extends('admin.layout', ['title' => t('Despesa')]);
$eur = fn (int $micro): string => SpendingService::eur($micro);
// Valor d'un camp en euros, sense zeros sobrers (0,005 i no 0,005000).
$input = fn (mixed $micro, int $decimals): string => $micro === null ? '' : rtrim(rtrim(number_format((int) $micro / 1_000_000, $decimals, ',', ''), '0'), ',');
$states = [
    'none' => [t('Sense pressupost'), 'text-ink-soft'],
    'ok' => [t('Dins del pressupost'), 'text-accent-ink'],
    'warning' => [t('Per sobre del 80 %'), 'text-danger'],
    'stopped' => [t('Aturat: pressupost esgotat'), 'text-danger font-semibold'],
];
$errors = \App\Core\Session::getFlash('_errors', []);
$tiles = [
    [t('Despesa del mes'), $eur($total)],
    [t('Previsió a final de mes'), $eur($forecast)],
    [t('Pressupost total'), $budgetTotal === null ? '—' : $eur($budgetTotal)],
];
?>
<h1 class="text-4xl"><em><?= e(t('Despesa')) ?></em></h1>
<p class="mt-2 max-w-3xl text-ink-soft"><?= e(t('Què costen Claude i les API externes aquest mes (UTC). Claude es calcula amb el cost real dels tokens; la resta, amb la quota fixa del pla i el preu per crida que indiquis. Les respostes de la memòria cau no compten.')) ?></p>

<ul class="mt-6 grid gap-4 sm:grid-cols-3">
  <?php foreach ($tiles as [$label, $value]): ?>
    <li class="card p-5">
      <p class="text-sm text-ink-soft"><?= e($label) ?></p>
      <p class="mt-1 font-display text-3xl font-semibold"><?= e($value) ?></p>
    </li>
  <?php endforeach; ?>
</ul>
<p class="mt-3 flex gap-2 text-sm text-ink-soft"><?= icon('info-circle', 'size-4 shrink-0') ?><?= e(t('Quan un servei arriba al 80 % del pressupost s\'avisa els administradors per correu; al 100 % s\'atura fins al mes següent i el sistema continua amb preus estimats.')) ?></p>

<section class="mt-10" aria-labelledby="despesa-serveis">
  <h2 id="despesa-serveis" class="text-2xl"><?= e(t('Per servei')) ?></h2>
  <div class="table-wrap mt-4">
    <table class="table">
      <thead>
        <tr>
          <th scope="col"><?= e(t('Servei')) ?></th><th scope="col"><?= e(t('Quota fixa')) ?></th><th scope="col"><?= e(t('Preu per crida')) ?></th>
          <th scope="col"><?= e(t('Crides (mes)')) ?></th><th scope="col"><?= e(t('Despesa')) ?></th><th scope="col"><?= e(t('Previsió')) ?></th>
          <th scope="col"><?= e(t('Pressupost')) ?></th><th scope="col"><?= e(t('Estat')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($services as $s): [$stateLabel, $stateClass] = $states[$s['state']]; ?>
          <tr>
            <th scope="row" class="font-semibold"><?= e(SpendingService::label((string) $s['provider'])) ?></th>
            <td class="whitespace-nowrap"><?= e($eur((int) $s['monthly_fee_micro'])) ?></td>
            <td class="whitespace-nowrap"><?= $s['provider'] === 'claude' ? e(t('Cost dels tokens')) : e(SpendingService::unitPrice((int) $s['price_per_call_micro'])) ?></td>
            <td><?= e(number_format((int) $s['calls'], 0, ',', '.')) ?></td>
            <td class="whitespace-nowrap font-semibold"><?= e($eur((int) $s['spent'])) ?></td>
            <td class="whitespace-nowrap"><?= e($eur((int) $s['forecast'])) ?></td>
            <td class="whitespace-nowrap"><?= $s['budget_micro'] === null ? '—' : e($eur((int) $s['budget_micro'])) . ($s['pct'] !== null ? ' · ' . e($s['pct']) . ' %' : '') ?></td>
            <td class="<?= e($stateClass) ?>"><?= e($stateLabel) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <details class="panel mt-4"<?= $errors !== [] ? ' open' : '' ?>>
    <summary class="cursor-pointer font-semibold"><?= e(t('Edita els costos i els pressupostos')) ?></summary>
    <p class="mt-3 text-sm text-ink-soft"><?= e(t('Imports en euros. Deixa el pressupost buit perquè el servei no s\'aturi mai. El pressupost inclou la quota fixa.')) ?></p>
    <?php if (is_array($errors) && $errors !== []): ?>
      <ul class="mt-3" role="alert">
        <?php foreach ($errors as $err): ?><li class="field-error"><?= e($err) ?></li><?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <div class="mt-4 grid gap-6">
      <?php foreach ($services as $s): $p = (string) $s['provider']; ?>
        <form method="post" action="/admin/despesa/<?= e($p) ?>" class="grid gap-3 border-t border-line pt-4 sm:grid-cols-2 lg:grid-cols-4" novalidate>
          <?= csrf_field() ?>
          <p class="font-semibold sm:col-span-2 lg:col-span-4"><?= e(SpendingService::label($p)) ?></p>
          <div>
            <label class="field-label" for="d-<?= e($p) ?>-fee"><?= e(t('Quota fixa mensual (€)')) ?></label>
            <input class="field-input" type="text" inputmode="decimal" id="d-<?= e($p) ?>-fee" name="monthly_fee" value="<?= e($input($s['monthly_fee_micro'], 2)) ?>">
          </div>
          <?php if ($p !== 'claude'): ?>
            <div>
              <label class="field-label" for="d-<?= e($p) ?>-price"><?= e(t('Preu per crida (€)')) ?></label>
              <input class="field-input" type="text" inputmode="decimal" id="d-<?= e($p) ?>-price" name="price_per_call" value="<?= e($input($s['price_per_call_micro'], 6)) ?>">
            </div>
          <?php else: ?>
            <p class="self-end text-sm text-ink-soft"><?= e(t('Claude es cobra pels tokens: el cost es calcula sol.')) ?></p>
          <?php endif; ?>
          <div>
            <label class="field-label" for="d-<?= e($p) ?>-budget"><?= e(t('Pressupost mensual (€)')) ?></label>
            <input class="field-input" type="text" inputmode="decimal" id="d-<?= e($p) ?>-budget" name="budget" value="<?= e($input($s['budget_micro'], 2)) ?>">
          </div>
          <div class="flex items-end"><button type="submit" class="btn-primary"><?= e(t('Desa')) ?></button></div>
        </form>
      <?php endforeach; ?>
    </div>
  </details>

  <form method="post" action="/admin/despesa/canvi" class="mt-4 flex flex-wrap items-end gap-3" novalidate>
    <?= csrf_field() ?>
    <div>
      <label class="field-label" for="d-rate"><?= e(t('Tipus de canvi (1 $ = … €)')) ?></label>
      <input class="field-input w-32" type="text" inputmode="decimal" id="d-rate" name="rate" value="<?= e(rtrim(rtrim(number_format($rate, 4, ',', ''), '0'), ',')) ?>" aria-describedby="d-rate-help">
    </div>
    <button type="submit" class="btn-ghost"><?= e(t('Desa el tipus de canvi')) ?></button>
    <p id="d-rate-help" class="w-full text-sm text-ink-soft"><?= e(t('Claude factura en dòlars: aquest valor converteix el cost a euros.')) ?></p>
  </form>
</section>

<section class="mt-10" aria-labelledby="despesa-families">
  <h2 id="despesa-families" class="text-2xl"><?= e(t('Per família aquest mes')) ?></h2>
  <p class="mt-1 text-sm text-ink-soft"><?= e(t('Només la part variable (tokens i crides); les quotes fixes són de tota la plataforma.')) ?></p>
  <div class="table-wrap mt-4">
    <table class="table">
      <thead><tr><th scope="col"><?= e(t('Família')) ?></th><th scope="col"><?= e(t('Despesa')) ?></th></tr></thead>
      <tbody>
        <?php if ($families === []): ?>
          <tr><td colspan="2" class="text-ink-soft"><?= e(t('Encara no hi ha consum aquest mes.')) ?></td></tr>
        <?php endif; ?>
        <?php foreach ($families as $f): ?>
          <tr>
            <th scope="row" class="font-semibold"><?= e($f['family_id'] === null ? t('Sistema') : ($f['name'] ?? t('Família esborrada'))) ?></th>
            <td class="whitespace-nowrap"><?= e($eur($f['spent'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="mt-10" aria-labelledby="despesa-historic">
  <h2 id="despesa-historic" class="text-2xl"><?= e(t('Últims mesos')) ?></h2>
  <p class="mt-1 text-sm text-ink-soft"><?= e(t('Calculat amb els preus i les quotes fixes actuals.')) ?></p>
  <div class="table-wrap mt-4">
    <table class="table">
      <thead><tr><th scope="col"><?= e(t('Mes')) ?></th><th scope="col"><?= e(t('Despesa')) ?></th></tr></thead>
      <tbody>
        <?php foreach (array_reverse($history) as $h): ?>
          <tr>
            <th scope="row" class="font-semibold"><?= e($h['month']) ?></th>
            <td class="whitespace-nowrap"><?= e($eur($h['spent'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
