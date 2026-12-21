<?php
/**
 * Graella de 3 mesos per marcar els dies disponibles: es tria el primer i l'últim dia d'un interval
 * i es desa com a finestra. Els dies que ja són d'una finestra enllacen a editar-la.
 * Sense JavaScript, la graella es pot consultar i el formulari complet continua funcionant.
 *
 * @var \App\Core\View $view
 * @var array{start: DateTimeImmutable, months: int, prev: ?DateTimeImmutable, next: ?DateTimeImmutable,
 *            windows: array<string, array{id: int, kind: string, first: bool, last: bool}>, holidays: array<string, string>,
 *            plans: array<string, list<string>>} $grid
 * @var array<string, string> $kinds
 * @var string $today
 */
$monthNames = array_map(static fn (string $m): string => t($m), ['gener', 'febrer', 'març', 'abril', 'maig', 'juny', 'juliol', 'agost', 'setembre', 'octubre', 'novembre', 'desembre']);
$weekdays = [t('dl'), t('dt'), t('dc'), t('dj'), t('dv'), t('ds'), t('dg')];
$start = $grid['start'];
$end = $start->modify('+' . ($grid['months'] - 1) . ' months');
$rangeLabel = $start->format('Y') === $end->format('Y')
    ? $monthNames[(int) $start->format('n') - 1] . ' – ' . $monthNames[(int) $end->format('n') - 1] . ' ' . $end->format('Y')
    : $monthNames[(int) $start->format('n') - 1] . ' ' . $start->format('Y') . ' – ' . $monthNames[(int) $end->format('n') - 1] . ' ' . $end->format('Y');
?>
<section id="graella" class="mt-8" aria-labelledby="graella-titol"
  x-data="rangePicker"
  data-label-one="<?= e(t(':date (1 dia)')) ?>"
  data-label-range="<?= e(t('Del :from al :to (:n dies)')) ?>"
  data-label-pick-end="<?= e(t('Tria l\'últim dia, o afegeix només aquest.')) ?>"
  data-error-overlap="<?= e(t('L\'interval inclou dies que ja són d\'una altra finestra.')) ?>"
  data-error-long="<?= e(t('Una finestra pot durar com a màxim :n dies.', ['n' => \App\Http\Controllers\Family\CalendarController::MAX_WINDOW_DAYS])) ?>"
  data-max-days="<?= e(\App\Http\Controllers\Family\CalendarController::MAX_WINDOW_DAYS) ?>">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div>
      <h2 id="graella-titol" class="section-title"><?= e(t('Marqueu els dies disponibles')) ?></h2>
      <p class="mt-1 text-sm text-ink-soft"><?= e(t('Toqueu el primer i l\'últim dia en què podeu marxar. Els dies ja marcats s\'obren per editar-los.')) ?></p>
    </div>
    <nav class="flex items-center gap-2" aria-label="<?= e(t('Mesos del calendari')) ?>">
      <?php if ($grid['prev'] !== null): ?>
        <a href="/calendari?mes=<?= e($grid['prev']->format('Y-m')) ?>#graella" class="btn-ghost w-11 px-0" aria-label="<?= e(t('Mesos anteriors')) ?>"><?= icon('chevron-right', 'size-4 rotate-180') ?></a>
      <?php else: ?>
        <span class="btn-ghost w-11 cursor-not-allowed px-0 opacity-40" aria-hidden="true"><?= icon('chevron-right', 'size-4 rotate-180') ?></span>
      <?php endif; ?>
      <span class="min-w-40 text-center text-sm font-semibold capitalize" aria-live="polite"><?= e($rangeLabel) ?></span>
      <?php if ($grid['next'] !== null): ?>
        <a href="/calendari?mes=<?= e($grid['next']->format('Y-m')) ?>#graella" class="btn-ghost w-11 px-0" aria-label="<?= e(t('Mesos següents')) ?>"><?= icon('chevron-right', 'size-4') ?></a>
      <?php else: ?>
        <span class="btn-ghost w-11 cursor-not-allowed px-0 opacity-40" aria-hidden="true"><?= icon('chevron-right', 'size-4') ?></span>
      <?php endif; ?>
    </nav>
  </div>

  <ul class="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-sm text-ink-soft" aria-label="<?= e(t('Llegenda')) ?>">
    <li class="flex items-center gap-2"><span class="cal-swatch cal-trip" aria-hidden="true"></span><?= e($kinds['trip'] ?? t('Viatge')) ?></li>
    <li class="flex items-center gap-2"><span class="cal-swatch cal-getaway" aria-hidden="true"></span><?= e($kinds['getaway'] ?? t('Escapada')) ?></li>
    <li class="flex items-center gap-2"><span class="cal-swatch cal-selected" aria-hidden="true"></span><?= e(t('Selecció')) ?></li>
    <li class="flex items-center gap-2"><span class="cal-holiday-dot is-legend" aria-hidden="true"></span><?= e(t('Festiu')) ?></li>
    <li class="flex items-center gap-2"><span class="cal-activity-dot is-legend" aria-hidden="true"></span><?= e(t('Activitat agendada')) ?></li>
  </ul>

  <div class="mt-4 grid gap-6 md:grid-cols-2 xl:grid-cols-3" x-on:click="pick">
    <?php for ($i = 0; $i < $grid['months']; $i++):
        $month = $start->modify("+{$i} months");
        $lead = (int) $month->format('N') - 1;
        $daysInMonth = (int) $month->format('t'); ?>
      <div class="card p-4">
        <h3 class="text-lg capitalize"><?= e($monthNames[(int) $month->format('n') - 1] . ' ' . $month->format('Y')) ?></h3>
        <div class="mt-3 grid grid-cols-7 text-center text-xs font-semibold uppercase text-ink-soft" aria-hidden="true">
          <?php foreach ($weekdays as $wd): ?><span class="py-1"><?= e($wd) ?></span><?php endforeach; ?>
        </div>
        <div class="grid grid-cols-7 gap-y-1" role="group" aria-label="<?= e($monthNames[(int) $month->format('n') - 1] . ' ' . $month->format('Y')) ?>">
          <?php for ($b = 0; $b < $lead; $b++): ?><span aria-hidden="true"></span><?php endfor; ?>
          <?php for ($d = 1; $d <= $daysInMonth; $d++):
              $date = $month->format('Y-m-') . str_pad((string) $d, 2, '0', STR_PAD_LEFT);
              $label = format_date($date);
              $holiday = $grid['holidays'][$date] ?? null;
              $win = $grid['windows'][$date] ?? null;
              $classes = 'cal-day' . ($date === $today ? ' is-today' : '') . ((int) date('N', strtotime($date)) >= 6 ? ' is-weekend' : '');
              $dot = $holiday !== null ? '<span class="cal-holiday-dot" aria-hidden="true"></span>' : '';
              $dayPlans = $grid['plans'][$date] ?? [];
              if ($dayPlans !== []) {
                  // Activitat agendada: punt verd i el nom a l'etiqueta accessible.
                  $dot .= '<span class="cal-activity-dot" aria-hidden="true"></span>';
                  $holiday = trim(($holiday ?? '') . ($holiday !== null ? ' · ' : '') . t('Agendat: :list', ['list' => implode(', ', $dayPlans)]));
              }
              $title = $holiday !== null ? ' title="' . e($holiday) . '"' : ''; ?>
            <?php if ($win !== null): ?>
              <a href="/calendari/<?= e($win['id']) ?>/edita" data-date="<?= e($date) ?>" data-marked="1"
                class="<?= e($classes . ' is-marked cal-' . $win['kind'] . ($win['first'] ? ' is-first' : '') . ($win['last'] ? ' is-last' : '')) ?>"<?= $title ?>
                aria-label="<?= e($label . ($holiday !== null ? ', ' . $holiday : '') . ': ' . ($kinds[$win['kind']] ?? $win['kind']) . '. ' . t('Edita la finestra')) ?>"><?= $d ?><?= $dot ?></a>
            <?php elseif ($date < $today): ?>
              <span class="<?= e($classes . ' is-past') ?>"<?= $title ?>><?= $d ?><?= $dot ?></span>
            <?php else: ?>
              <button type="button" data-date="<?= e($date) ?>" data-label="<?= e($label) ?>" aria-pressed="false"
                class="<?= e($classes) ?>"<?= $title ?>
                aria-label="<?= e($label . ($holiday !== null ? ', ' . $holiday : '')) ?>"><?= $d ?><?= $dot ?></button>
            <?php endif; ?>
          <?php endfor; ?>
        </div>
      </div>
    <?php endfor; ?>
  </div>

  <form method="post" action="/calendari" class="cal-bar" x-show="hasSelection" x-cloak novalidate aria-live="polite">
    <?= csrf_field() ?>
    <input type="hidden" name="starts_on" x-bind:value="startsOn">
    <input type="hidden" name="ends_on" x-bind:value="endsOn">
    <input type="hidden" name="mes" value="<?= e($start->format('Y-m')) ?>">
    <div class="min-w-0 flex-1">
      <p class="font-semibold" x-text="summary"></p>
      <p class="text-sm text-ink-soft" x-show="waitingEnd" x-text="pickEndLabel"></p>
      <p class="text-sm font-semibold text-danger" x-show="error" x-text="error"></p>
    </div>
    <fieldset class="flex flex-wrap items-center gap-3">
      <legend class="sr-only"><?= e(t('Tipus')) ?></legend>
      <?php foreach ($kinds as $value => $text): ?>
        <label class="flex min-h-11 items-center gap-2 text-sm font-semibold">
          <input type="radio" name="kind" value="<?= e($value) ?>" x-ref="<?= e('kind_' . $value) ?>"<?= $value === 'trip' ? ' checked' : '' ?>><?= e($text) ?>
        </label>
      <?php endforeach; ?>
    </fieldset>
    <div class="flex flex-wrap items-center gap-2">
      <button type="submit" class="btn-primary" x-bind:disabled="blocked"><?= icon('calendar-plus', 'size-4') ?><?= e(t('Afegeix')) ?></button>
      <button type="button" class="btn-ghost" x-on:click="moreOptions"><?= e(t('Més opcions')) ?></button>
      <button type="button" class="btn-ghost w-11 px-0" x-on:click="clear" aria-label="<?= e(t('Desfés la selecció')) ?>"><?= icon('x', 'size-4') ?></button>
    </div>
  </form>
</section>
