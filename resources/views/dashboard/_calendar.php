<?php
/**
 * Calendari de 3 mesos de l'inici: marca els períodes del calendari de la família i, en tocar-ne
 * un, mostra les seves propostes a sota (sense JavaScript: cada dia és un enllaç).
 *
 * @var \App\Core\View $view
 * @var array{start: DateTimeImmutable, months: int, prev: ?DateTimeImmutable, next: ?DateTimeImmutable,
 *            windows: array<string, array{id: int, kind: string, first: bool, last: bool}>,
 *            periods: array<int, array{cards: int, running: bool}>, plans: array<string, list<string>>} $grid
 * @var list<array<string, mixed>> $agenda Activitats agendades d'avui endavant
 * @var array<string, mixed>|null $selected
 * @var string $today
 */
$monthNames = array_map(static fn (string $m): string => t($m), ['gener', 'febrer', 'març', 'abril', 'maig', 'juny', 'juliol', 'agost', 'setembre', 'octubre', 'novembre', 'desembre']);
$weekdays = [t('dl'), t('dt'), t('dc'), t('dj'), t('dv'), t('ds'), t('dg')];
$start = $grid['start'];
$end = $start->modify('+' . ($grid['months'] - 1) . ' months');
$rangeLabel = $start->format('Y') === $end->format('Y')
    ? $monthNames[(int) $start->format('n') - 1] . ' – ' . $monthNames[(int) $end->format('n') - 1] . ' ' . $end->format('Y')
    : $monthNames[(int) $start->format('n') - 1] . ' ' . $start->format('Y') . ' – ' . $monthNames[(int) $end->format('n') - 1] . ' ' . $end->format('Y');
$selectedId = $selected !== null ? (int) $selected['window']['id'] : null;
$finestra = $selectedId !== null ? '&finestra=' . $selectedId : '';
?>
<section id="calendari-propostes" class="mt-10" aria-labelledby="calendari-propostes-titol">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div>
      <h2 id="calendari-propostes-titol" class="section-title"><?= th('El vostre :em', ['em' => '<em>' . e(t('calendari')) . '</em>']) ?></h2>
      <p class="mt-1 text-sm text-ink-soft"><?= e(t('Toqueu un període per veure\'n les propostes.')) ?></p>
    </div>
    <nav class="flex items-center gap-2" aria-label="<?= e(t('Mesos del calendari')) ?>">
      <?php if ($grid['prev'] !== null): ?>
        <a href="/?mes=<?= e($grid['prev']->format('Y-m') . $finestra) ?>#calendari-propostes" class="btn-ghost w-11 px-0" aria-label="<?= e(t('Mesos anteriors')) ?>"><?= icon('chevron-right', 'size-4 rotate-180') ?></a>
      <?php else: ?>
        <span class="btn-ghost w-11 cursor-not-allowed px-0 opacity-40" aria-hidden="true"><?= icon('chevron-right', 'size-4 rotate-180') ?></span>
      <?php endif; ?>
      <span class="min-w-40 text-center text-sm font-semibold capitalize"><?= e($rangeLabel) ?></span>
      <?php if ($grid['next'] !== null): ?>
        <a href="/?mes=<?= e($grid['next']->format('Y-m') . $finestra) ?>#calendari-propostes" class="btn-ghost w-11 px-0" aria-label="<?= e(t('Mesos següents')) ?>"><?= icon('chevron-right', 'size-4') ?></a>
      <?php else: ?>
        <span class="btn-ghost w-11 cursor-not-allowed px-0 opacity-40" aria-hidden="true"><?= icon('chevron-right', 'size-4') ?></span>
      <?php endif; ?>
    </nav>
  </div>

  <ul class="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-sm text-ink-soft" aria-label="<?= e(t('Llegenda')) ?>">
    <li class="flex items-center gap-2"><span class="cal-swatch cal-trip" aria-hidden="true"></span><?= e(t('Viatge amb propostes')) ?></li>
    <li class="flex items-center gap-2"><span class="cal-swatch cal-getaway" aria-hidden="true"></span><?= e(t('Escapada amb propostes')) ?></li>
    <li class="flex items-center gap-2"><span class="cal-swatch cal-empty" aria-hidden="true"></span><?= e(t('Sense propostes encara')) ?></li>
    <li class="flex items-center gap-2"><span class="cal-activity-dot is-legend" aria-hidden="true"></span><?= e(t('Activitat agendada')) ?></li>
  </ul>

  <div class="mt-4 grid gap-6 md:grid-cols-2 xl:grid-cols-3">
    <?php for ($i = 0; $i < $grid['months']; $i++):
        $month = $start->modify("+{$i} months");
        $lead = (int) $month->format('N') - 1;
        $daysInMonth = (int) $month->format('t');
        $monthLabel = $monthNames[(int) $month->format('n') - 1] . ' ' . $month->format('Y'); ?>
      <div class="card p-4">
        <h3 class="text-lg capitalize"><?= e($monthLabel) ?></h3>
        <div class="mt-3 grid grid-cols-7 text-center text-xs font-semibold uppercase text-ink-soft" aria-hidden="true">
          <?php foreach ($weekdays as $wd): ?><span class="py-1"><?= e($wd) ?></span><?php endforeach; ?>
        </div>
        <div class="grid grid-cols-7 gap-y-1" role="group" aria-label="<?= e($monthLabel) ?>">
          <?php for ($b = 0; $b < $lead; $b++): ?><span aria-hidden="true"></span><?php endfor; ?>
          <?php for ($d = 1; $d <= $daysInMonth; $d++):
              $date = $month->format('Y-m-') . str_pad((string) $d, 2, '0', STR_PAD_LEFT);
              $win = $grid['windows'][$date] ?? null;
              $dayPlans = $grid['plans'][$date] ?? [];
              $planDot = $dayPlans !== [] ? '<span class="cal-activity-dot" aria-hidden="true"></span>' : '';
              $planText = $dayPlans !== [] ? ' · ' . t('Agendat: :list', ['list' => implode(', ', $dayPlans)]) : '';
              $classes = 'cal-day' . ($date === $today ? ' is-today' : '') . ((int) date('N', strtotime($date)) >= 6 ? ' is-weekend' : '') . ($date < $today ? ' is-past' : ''); ?>
            <?php if ($win !== null):
                $period = $grid['periods'][$win['id']] ?? ['cards' => 0, 'running' => false];
                $state = $period['cards'] > 0
                    ? tn(':n proposta', ':n propostes', $period['cards'])
                    : ($period['running'] ? t('Preparant propostes…') : t('Sense propostes encara'));
                $kindClass = $period['cards'] > 0 ? 'cal-' . $win['kind'] : 'cal-empty';
                $isCurrent = $win['id'] === $selectedId; ?>
              <a href="<?= e('/?mes=' . $start->format('Y-m') . '&finestra=' . $win['id'] . '#periode') ?>"
                class="<?= e($classes . ' is-marked ' . $kindClass . ($win['first'] ? ' is-first' : '') . ($win['last'] ? ' is-last' : '') . ($isCurrent ? ' is-current' : '')) ?>"
                <?= $isCurrent ? 'aria-current="true"' : '' ?>
                aria-label="<?= e(format_date($date) . ': ' . t($win['kind'] === 'trip' ? 'Viatge' : 'Escapada') . ', ' . $state . $planText) ?>"><?= $d ?><?= $planDot ?></a>
            <?php elseif ($dayPlans !== []): ?>
              <a href="#agenda-inici" class="<?= e($classes) ?>" aria-label="<?= e(format_date($date) . $planText) ?>" title="<?= e(implode(', ', $dayPlans)) ?>"><?= $d ?><?= $planDot ?></a>
            <?php else: ?>
              <span class="<?= e($classes) ?>"><?= $d ?></span>
            <?php endif; ?>
          <?php endfor; ?>
        </div>
      </div>
    <?php endfor; ?>
  </div>

  <div id="agenda-inici" class="scroll-mt-4">
    <?= $view->partial('activities._agenda-list', ['plans' => $agenda, 'back' => '/?mes=' . $start->format('Y-m'), 'headingId' => 'agenda-inici-titol']) ?>
  </div>

  <div id="periode" class="scroll-mt-4">
    <?php if ($selected !== null): ?>
      <?= $view->partial('dashboard._window', ['g' => $selected, 'back' => '/?mes=' . $start->format('Y-m') . '&finestra=' . $selectedId, 'compact' => true, 'idPrefix' => 'periode-finestra-']) ?>
    <?php elseif ($grid['windows'] === []): ?>
      <p class="mt-4 text-ink-soft"><?= th('No teniu cap període marcat en aquests mesos. :link per rebre propostes.', ['link' => '<a href="/calendari">' . e(t('Marqueu-ne un al calendari')) . '</a>']) ?></p>
    <?php endif; ?>
  </div>
</section>
