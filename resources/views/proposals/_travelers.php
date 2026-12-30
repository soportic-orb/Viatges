<?php
/**
 * «Qui hi va» (0.19.0): viatgers de la família que van a aquesta proposta. Les cerques de vols i hotels, la
 * vigilància de preus i les reserves fan servir només aquests viatgers.
 *
 * @var \App\Core\View $view
 * @var array<string, mixed> $p
 * @var list<array<string, mixed>> $travelers Tots els viatgers de la família
 * @var list<int>|null $travelerIds Triats (null: tota la família)
 */
use App\Services\Family\Age;

$at = new \DateTimeImmutable((string) $p['starts_on']);
$options = [];
foreach ($travelers as $t) {
    $options[(string) $t['id']] = $t['kind'] === 'child'
        ? t(':name (:age anys)', ['name' => (string) $t['display_name'], 'age' => Age::at((int) $t['birth_month'], (int) $t['birth_year'], $at)])
        : t(':name (adult)', ['name' => (string) $t['display_name']]);
}
$selected = $travelerIds ?? array_map(static fn (array $t): int => (int) $t['id'], $travelers);
$going = count($selected);
?>
<section class="panel mt-10" id="qui-hi-va" aria-labelledby="titol-qui-hi-va">
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div>
      <p class="kicker flex items-center gap-1"><?= icon('users', 'size-4') ?><?= e(t('Qui hi va')) ?></p>
      <h2 id="titol-qui-hi-va" class="mt-1 text-lg font-semibold"><?= e($travelerIds === null
          ? t('Tota la família')
          : tn(':n viatger de :total', ':n viatgers de :total', $going, ['total' => count($travelers)])) ?></h2>
    </div>
  </div>
  <p class="mt-1 text-sm text-ink-soft"><?= e(t('Els vols, els hotels per reservar, la vigilància del preu i les reserves són només per a qui hi va.')) ?>
    <?php if ($travelerIds !== null): ?><?= e(t('El pressupost del pla es va calcular per a tota la família.')) ?><?php endif; ?></p>
  <form method="post" action="/propostes/<?= (int) $p['id'] ?>/viatgers" class="mt-4 grid gap-4">
    <?= csrf_field() ?>
    <?= $view->partial('components.checks', ['name' => 'travelers', 'legend' => t('Marqueu qui viatjarà'), 'options' => $options, 'selected' => $selected]) ?>
    <div><button type="submit" class="btn-ghost"><?= icon('check', 'size-4') ?><?= e(t('Desa qui hi va')) ?></button></div>
  </form>
</section>
