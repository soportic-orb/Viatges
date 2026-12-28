<?php
/** @var \App\Core\View $view */
/** @var list<array{card: array<string, mixed>, watch: array<string, mixed>|null, history: list<array<string, mixed>>, votes: array{up: int, down: int, mine: int}}> $saved */
/** @var list<array{id: int, name: string, dates: string}> $toRate */
/** @var list<array<string, mixed>> $trips */
/** @var int $defaultThreshold */
$view->extends('layouts.app', ['title' => t('Guardats')]);
$thresholds = [5 => '5 %', 10 => '10 %', 15 => '15 %', 20 => '20 %', 25 => '25 %', 30 => '30 %'];
$stars = static function (?int $n): string {
    $out = '';
    for ($i = 1; $i <= 5; $i++) {
        $out .= icon($n !== null && $i <= $n ? 'star-filled' : 'star', 'size-4');
    }
    return $out;
};
?>
<p class="kicker"><?= e(t('Seguiment')) ?></p>
<h1 class="mt-2 text-4xl"><?= e(t('Guardats')) ?></h1>
<p class="mt-2 max-w-2xl text-ink-soft"><?= e(t('Les propostes que us agraden. Voteu-les per decidir en família i vigileu-ne el preu: cada matí el tornem a consultar i us avisem per correu si baixa.')) ?></p>

<section class="mt-8" aria-labelledby="propostes-guardades">
  <h2 id="propostes-guardades" class="section-title"><?= e(t('Propostes guardades')) ?></h2>
  <?php if ($saved === []): ?>
    <div class="panel mt-4">
      <p><?= e(t('Encara no heu guardat cap proposta per a les properes dates.')) ?></p>
      <a href="/" class="btn-primary mt-4"><?= icon('bookmark', 'size-4') ?><?= e(t('Mira les propostes del tauler')) ?></a>
    </div>
  <?php endif; ?>
  <ul class="mt-4 grid gap-5">
    <?php foreach ($saved as $s):
      $c = $s['card'];
      $id = (int) $c['id'];
      $w = $s['watch'];
      $watching = $w !== null && (int) $w['is_active'] === 1;
      $prices = array_values(array_filter(array_column($s['history'], 'price_cents'), static fn ($v): bool => $v !== null));
      $stripe = !empty($c['campervan']) ? ' card-campervan' : ($c['kind'] === 'getaway' ? ' card-getaway' : '');
      $deltaDown = $c['delta_cents'] < 0;
      ?>
      <li class="card<?= $stripe ?> grid gap-0 md:grid-cols-[minmax(0,15rem)_1fr]">
        <?= $view->partial('components.photo', ['photo' => $c['photo'] ?? null, 'name' => $c['name'], 'class' => 'aspect-[16/10] md:aspect-auto md:h-full', 'href' => $c['url']]) ?>
        <div class="flex flex-col gap-4 p-5">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
              <p class="kicker"><?= e($c['kicker']) ?></p>
              <h3 class="mt-1 font-display text-xl font-semibold"><a href="<?= e($c['url']) ?>" class="text-ink"><?= e($c['name']) ?></a></h3>
              <p class="text-sm text-ink-soft"><?= e($c['dates']) ?></p>
            </div>
            <div class="text-right">
              <p class="text-xs text-ink-soft"><?= e(t($c['is_estimate'] ? 'Total estimat' : 'Total')) ?></p>
              <p class="font-display text-2xl font-semibold"><?= e(format_eur($c['total_cents'])) ?></p>
              <?php if ($c['delta_cents'] !== 0): ?>
                <p class="inline-flex items-center gap-1 text-sm font-semibold <?= $deltaDown ? 'text-accent-ink' : 'text-ink-soft' ?>">
                  <?= icon($deltaDown ? 'arrow-down-right' : 'arrow-up-right', 'size-4') ?>
                  <?= e(($deltaDown ? '−' : '+') . format_eur(abs($c['delta_cents']))) ?>
                  <span class="sr-only"><?= e(t($deltaDown ? 'menys que a la consulta anterior' : 'més que a la consulta anterior')) ?></span>
                </p>
              <?php endif; ?>
            </div>
          </div>

          <div class="grid gap-4 lg:grid-cols-2">
            <!-- Vots de la família -->
            <div>
              <p class="text-sm font-semibold"><?= e(t('Què en pensa la família?')) ?></p>
              <div class="mt-2 flex flex-wrap gap-2">
                <?php foreach ([1 => ['heart', t('M\'agrada'), $s['votes']['up']], -1 => ['thumb-down', t('No m\'agrada'), $s['votes']['down']]] as $value => [$ic, $label, $count]): ?>
                  <form method="post" action="/propostes/<?= e($id) ?>/vota">
                    <?= csrf_field() ?>
                    <input type="hidden" name="value" value="<?= e($value) ?>">
                    <input type="hidden" name="back" value="/guardats">
                    <button type="submit" class="chip" aria-pressed="<?= $s['votes']['mine'] === $value ? 'true' : 'false' ?>">
                      <?= icon($ic, 'size-4') ?><?= e($label) ?> <span class="font-bold"><?= e($count) ?></span><span class="sr-only"> <?= e(tn('vot per a :name', 'vots per a :name', (int) $count, ['name' => $c['name']])) ?></span>
                    </button>
                  </form>
                <?php endforeach; ?>
              </div>
            </div>

            <!-- Historial de preus -->
            <div>
              <p class="text-sm font-semibold"><?= e(t('Historial del preu')) ?></p>
              <?php if (count($prices) >= 2):
                $min = min($prices);
                $max = max($prices);
                $n = count($prices);
                $points = [];
                foreach ($prices as $i => $v) {
                    $x = round($i * 200 / ($n - 1), 1);
                    $y = $max === $min ? 20 : round(36 - ($v - $min) * 32 / ($max - $min), 1);
                    $points[] = "{$x},{$y}";
                }
                ?>
                <svg viewBox="0 0 200 40" class="mt-2 h-10 w-full max-w-xs text-accent-ink" aria-hidden="true" focusable="false" preserveAspectRatio="none">
                  <polyline points="<?= e(implode(' ', $points)) ?>" fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke"/>
                </svg>
                <p class="text-sm text-ink-soft"><?= e(t(':n consultes · mínim :min · màxim :max · ara :now', ['n' => $n, 'min' => format_eur($min), 'max' => format_eur($max), 'now' => format_eur((int) end($prices))])) ?></p>
              <?php elseif ($watching): ?>
                <p class="mt-2 text-sm text-ink-soft"><?= e(t('Encara no hi ha historial: el preu es consulta cada dia al matí.')) ?></p>
              <?php else: ?>
                <p class="mt-2 text-sm text-ink-soft"><?= e(t('Activa la vigilància per anar guardant l\'historial del preu.')) ?></p>
              <?php endif; ?>
            </div>
          </div>

          <!-- Vigilància de preu (de cada usuari) -->
          <div class="flex flex-wrap items-end gap-3 border-t border-line pt-4">
            <form method="post" action="/propostes/<?= e($id) ?>/vigila" class="flex flex-wrap items-end gap-3">
              <?= csrf_field() ?>
              <input type="hidden" name="back" value="/guardats">
              <div>
                <label class="field-label" for="llindar-<?= e($id) ?>"><?= e(t('Avisa\'m si baixa com a mínim')) ?></label>
                <select class="field-select" id="llindar-<?= e($id) ?>" name="threshold_pct">
                  <?php $currentThreshold = $w !== null ? (int) $w['threshold_pct'] : $defaultThreshold; ?>
                  <?php foreach ($thresholds as $v => $label): ?>
                    <option value="<?= e($v) ?>"<?= $v === $currentThreshold ? ' selected' : '' ?>><?= e($label) ?></option>
                  <?php endforeach; ?>
                  <?php if (!isset($thresholds[$currentThreshold])): ?><option value="<?= e($currentThreshold) ?>" selected><?= e($currentThreshold) ?> %</option><?php endif; ?>
                </select>
              </div>
              <button type="submit" class="<?= $watching ? 'btn-ghost' : 'btn-primary' ?>">
                <?= icon('bell', 'size-4') ?><?= e(t($watching ? 'Desa el llindar' : 'Vigila el preu')) ?><span class="sr-only"> <?= e(t('de :name', ['name' => $c['name']])) ?></span>
              </button>
            </form>
            <?php if ($watching): ?>
              <form method="post" action="/propostes/<?= e($id) ?>/deixa-de-vigilar">
                <?= csrf_field() ?>
                <input type="hidden" name="back" value="/guardats">
                <button type="submit" class="btn-ghost"><?= icon('bell-off', 'size-4') ?><?= e(t('Deixa de vigilar')) ?><span class="sr-only"> <?= e($c['name']) ?></span></button>
              </form>
              <p class="w-full text-sm text-ink-soft"><?= e(t('Vigiles aquesta proposta des de :price.', ['price' => format_eur((int) $w['baseline_cents'])])) ?>
                <?php if ($w['last_checked_at'] !== null): ?><?= e(t('Última consulta: :date.', ['date' => format_datetime((string) $w['last_checked_at'])])) ?><?php endif; ?></p>
            <?php endif; ?>
          </div>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
</section>

<?php if ($toRate !== []): ?>
<section class="mt-12" aria-labelledby="per-valorar">
  <h2 id="per-valorar" class="section-title"><?= e(t('Heu fet aquests viatges?')) ?></h2>
  <p class="mt-1 text-ink-soft"><?= e(t('Marqueu-los com a fets i valoreu-los: les properes propostes en tindran en compte els gustos.')) ?></p>
  <ul class="mt-4 grid gap-4 md:grid-cols-2">
    <?php foreach ($toRate as $t): ?>
      <li class="panel">
        <p class="font-display text-lg font-semibold"><a href="/propostes/<?= e($t['id']) ?>" class="text-ink"><?= e($t['name']) ?></a></p>
        <p class="text-sm text-ink-soft"><?= e($t['dates']) ?></p>
        <form method="post" action="/propostes/<?= e($t['id']) ?>/fet" class="mt-3 grid gap-3">
          <?= csrf_field() ?>
          <fieldset class="fieldset">
            <legend class="field-label"><?= e(t('Valoració (opcional)')) ?></legend>
            <div class="flex flex-wrap gap-2">
              <?php for ($i = 1; $i <= 5; $i++): ?>
                <label class="chip cursor-pointer">
                  <input type="radio" name="rating" value="<?= e($i) ?>" class="size-4 accent-[var(--accent-btn)]">
                  <?= e(tn(':n estrella', ':n estrelles', $i)) ?>
                </label>
              <?php endfor; ?>
            </div>
          </fieldset>
          <div>
            <label class="field-label" for="nota-<?= e($t['id']) ?>"><?= e(t('Nota (opcional)')) ?></label>
            <textarea class="field-input" id="nota-<?= e($t['id']) ?>" name="note" rows="2" maxlength="500"></textarea>
          </div>
          <div><button type="submit" class="btn-primary"><?= icon('check', 'size-4') ?><?= e(t('Marca com a fet')) ?><span class="sr-only"> <?= e($t['name']) ?></span></button></div>
        </form>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<section class="mt-12" aria-labelledby="fets">
  <h2 id="fets" class="section-title"><?= e(t('Viatges fets')) ?></h2>
  <?php if ($trips === []): ?>
    <p class="mt-2 text-ink-soft"><?= e(t('Encara no n\'heu marcat cap.')) ?></p>
  <?php else: ?>
    <ul class="mt-4 grid gap-3">
      <?php foreach ($trips as $t): $rating = $t['rating'] !== null ? (int) $t['rating'] : null; ?>
        <li class="panel flex flex-wrap items-start justify-between gap-3">
          <div class="min-w-0">
            <p class="font-semibold">
              <?php if ($t['proposal_id'] !== null): ?><a href="/propostes/<?= e($t['proposal_id']) ?>"><?= e($t['destination_name']) ?></a><?php else: ?><?= e($t['destination_name']) ?><?php endif; ?>
            </p>
            <p class="text-sm text-ink-soft"><?= e(\App\Services\Engine\ProposalPresenter::dates($t)) ?></p>
            <p class="mt-1 flex items-center gap-0.5 text-accent-ink" <?= $rating !== null ? '' : 'hidden' ?>>
              <?= $stars($rating) ?><span class="sr-only"><?= e(t(':n de 5 estrelles', ['n' => (int) $rating])) ?></span>
            </p>
            <?php if (!empty($t['note'])): ?><p class="mt-1 text-sm"><?= e($t['note']) ?></p><?php endif; ?>
          </div>
          <form method="post" action="/viatges-fets/<?= e($t['id']) ?>/esborra" x-data="confirmSubmit" data-message="<?= e(t('Vols treure :name dels viatges fets?', ['name' => $t['destination_name']])) ?>" x-on:submit="confirm">
            <?= csrf_field() ?>
            <button type="submit" class="btn-ghost text-sm"><?= icon('trash', 'size-4') ?><?= e(t('Treu')) ?><span class="sr-only"> <?= e(t(':name dels viatges fets', ['name' => $t['destination_name']])) ?></span></button>
          </form>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
