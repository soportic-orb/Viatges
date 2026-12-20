<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed> $p */
/** @var array<string, mixed> $card */
/** @var list<array<string, mixed>> $items */
/** @var array<string, mixed>|null $composition */
/** @var array{watch: array<string, mixed>|null, votes: array{up: int, down: int, mine: int}, defaultThreshold: int}|null $follow */
/** @var array<string, array{value: float, weight: int, label: string}> $breakdown */
/** @var list<array<string, mixed>> $shares */
/** @var bool $isAdmin */
/** @var array<int, string> $shareTargets */
/** @var string|null $origin */
use App\Services\Engine\ProposalPresenter;

$view->extends('layouts.app', ['title' => (string) $p['destination_name']]);
$byKind = ['transport' => [], 'lodging' => [], 'activity' => [], 'day' => []];
$byId = [];
foreach ($items as $it) {
    $byKind[$it['kind']][] = $it;
    $byId[(int) $it['id']] = $it;
}
$recommendedId = (int) ($composition['lodging']['item_id'] ?? 0);
if ($recommendedId === 0) {
    foreach ($byKind['lodging'] as $l) {
        if (!empty($l['data']['included_in_total'])) {
            $recommendedId = (int) $l['id'];
            break;
        }
    }
}
$lodgingTypes = (array) \App\Core\Config::get('catalog.lodging_types', []) + ['vacation_rental' => 'Apartament turístic'];
$included = array_values(array_filter(array_merge($byKind['transport'], $byKind['lodging']),
    static fn (array $it): bool => $it['kind'] === 'transport' || !empty($it['data']['included_in_total'])));
$self = '/propostes/' . (int) $p['id'];
$priceLine = static function (array $it): string {
    if ($it['price_cents'] === null) {
        return '';
    }
    return format_eur((int) $it['price_cents']);
};
?>
<section class="card on-dark bg-dark" aria-labelledby="titol-proposta">
  <div class="relative">
    <?= $view->partial('components.photo', ['photo' => $card['photo'], 'name' => (string) $p['destination_name'], 'class' => 'aspect-[4/3] sm:aspect-[21/9]', 'fallbackLabel' => false]) ?>
    <div class="hero-overlay pointer-events-none absolute inset-0"></div>
    <div class="pointer-events-none absolute inset-x-0 bottom-0 p-5 pb-10 sm:p-8 sm:pb-12">
      <p class="kicker"><?= e($card['kicker']) ?><?= $p['status'] === 'saved' ? ' · Guardada' : '' ?></p>
      <h1 id="titol-proposta" class="mt-1 text-4xl text-on-dark sm:text-5xl"><em><?= e($p['destination_name']) ?></em></h1>
      <p class="mt-2 text-on-dark-soft"><?= e($card['dates']) ?></p>
    </div>
  </div>
  <div class="flex flex-wrap items-center justify-between gap-4 p-5 sm:px-8">
    <dl class="grid grid-cols-2 gap-x-8 gap-y-3 text-sm sm:flex sm:flex-wrap">
      <div><dt class="text-on-dark-soft">Trajecte</dt><dd class="flex items-center gap-1 font-semibold text-on-dark"><?= icon($card['transport_icon'], 'size-4') ?><?= e($card['transport']) ?></dd></div>
      <div><dt class="text-on-dark-soft">Allotjament</dt><dd class="font-semibold text-on-dark"><?= e($card['lodging']) ?></dd></div>
      <div><dt class="text-on-dark-soft">Activitats</dt><dd class="font-semibold text-on-dark"><?= e($card['activities']) ?></dd></div>
      <div><dt class="text-on-dark-soft">Encaix</dt><dd class="font-semibold text-on-dark"><?= e($card['fit']) ?>%</dd></div>
      <div><dt class="text-on-dark-soft">Total<?= $p['total_is_estimate'] ? ' estimat' : '' ?></dt><dd class="font-display text-2xl font-semibold text-on-dark"><?= e(format_eur((int) $p['total_cents'])) ?></dd></div>
    </dl>
    <?php if ($p['status'] !== 'discarded'): ?>
      <div class="flex items-center gap-2">
        <form method="post" action="<?= e($self) ?>/guarda">
          <?= csrf_field() ?>
          <input type="hidden" name="back" value="<?= e($self) ?>">
          <button type="submit" class="<?= $p['status'] === 'saved' ? 'btn-on-dark' : 'btn-primary' ?>" aria-pressed="<?= $p['status'] === 'saved' ? 'true' : 'false' ?>">
            <?= icon($p['status'] === 'saved' ? 'bookmark-filled' : 'bookmark', 'size-4') ?><?= $p['status'] === 'saved' ? 'Guardada' : 'Guarda' ?>
          </button>
        </form>
        <?php if ($p['status'] !== 'saved'): ?>
          <form method="post" action="<?= e($self) ?>/descarta">
            <?= csrf_field() ?>
            <input type="hidden" name="back" value="/">
            <button type="submit" class="btn-on-dark"><?= icon('x', 'size-4') ?>Descarta</button>
          </form>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php if ($follow !== null):
  $w = $follow['watch'];
  $watching = $w !== null && (int) $w['is_active'] === 1;
  $currentThreshold = $w !== null ? (int) $w['threshold_pct'] : $follow['defaultThreshold'];
  ?>
  <section class="panel mt-6 flex flex-wrap items-end justify-between gap-4" aria-labelledby="seguiment">
    <div>
      <h2 id="seguiment" class="text-base font-semibold">Què en pensa la família?</h2>
      <div class="mt-2 flex flex-wrap gap-2">
        <?php foreach ([1 => ['thumb-up', 'A favor', $follow['votes']['up']], -1 => ['thumb-down', 'En contra', $follow['votes']['down']]] as $value => [$ic, $label, $count]): ?>
          <form method="post" action="<?= e($self) ?>/vota">
            <?= csrf_field() ?>
            <input type="hidden" name="value" value="<?= e($value) ?>">
            <input type="hidden" name="back" value="<?= e($self) ?>">
            <button type="submit" class="chip" aria-pressed="<?= $follow['votes']['mine'] === $value ? 'true' : 'false' ?>"><?= icon($ic, 'size-4') ?><?= e($label) ?> <span class="font-bold"><?= e($count) ?></span><span class="sr-only"> vots</span></button>
          </form>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="flex flex-wrap items-end gap-3">
      <form method="post" action="<?= e($self) ?>/vigila" class="flex flex-wrap items-end gap-3">
        <?= csrf_field() ?>
        <input type="hidden" name="back" value="<?= e($self) ?>">
        <div>
          <label class="field-label" for="llindar">Avisa'm si el preu baixa com a mínim</label>
          <select class="field-select" id="llindar" name="threshold_pct">
            <?php foreach ([5, 10, 15, 20, 25, 30] as $v): ?><option value="<?= e($v) ?>"<?= $v === $currentThreshold ? ' selected' : '' ?>><?= e($v) ?> %</option><?php endforeach; ?>
          </select>
        </div>
        <button type="submit" class="<?= $watching ? 'btn-ghost' : 'btn-primary' ?>"><?= icon('bell', 'size-4') ?><?= $watching ? 'Desa el llindar' : 'Vigila el preu' ?></button>
      </form>
      <?php if ($watching): ?>
        <form method="post" action="<?= e($self) ?>/deixa-de-vigilar">
          <?= csrf_field() ?>
          <input type="hidden" name="back" value="<?= e($self) ?>">
          <button type="submit" class="btn-ghost"><?= icon('bell-off', 'size-4') ?>Deixa de vigilar</button>
        </form>
      <?php endif; ?>
    </div>
    <p class="w-full text-sm text-ink-soft"><?= $watching ? 'Vigiles el preu des de ' . e(format_eur((int) $w['baseline_cents'])) . '. ' : '' ?><a href="/guardats">Mira l'historial de preus i les altres guardades</a></p>
  </section>
<?php endif; ?>

<?php if ($p['status'] === 'discarded'): ?>
  <div class="panel mt-6 flex flex-wrap items-center justify-between gap-3" role="status">
    <p>Heu descartat aquesta proposta.</p>
    <form method="post" action="<?= e($self) ?>/restaura">
      <?= csrf_field() ?>
      <input type="hidden" name="back" value="<?= e($self) ?>">
      <button type="submit" class="btn-ghost"><?= icon('refresh', 'size-4') ?>Recupera-la</button>
    </form>
  </div>
<?php endif; ?>

<div class="mt-8 grid gap-8 lg:grid-cols-[minmax(0,1fr)_22rem]">
  <div class="min-w-0">
    <section aria-labelledby="pla">
      <h2 id="pla" class="section-title">Per què us el proposo</h2>
      <?php if ($p['compose_status'] === 'done' && is_array($composition)): ?>
        <p class="mt-3 max-w-3xl"><?= e($composition['why'] ?? '') ?></p>
        <h3 class="mt-8 text-xl">Pla dia a dia</h3>
        <ol class="mt-3 grid gap-3">
          <?php foreach ($byKind['day'] as $day): ?>
            <li class="panel">
              <p class="kicker">Dia <?= e($day['day_number']) ?></p>
              <h4 class="mt-1 text-lg font-semibold"><?= e($day['title']) ?></h4>
              <p class="mt-1 text-ink-soft"><?= e($day['data']['summary'] ?? '') ?></p>
              <?php $acts = array_filter(array_map(static fn ($id) => $byId[(int) $id] ?? null, (array) ($day['data']['activity_item_ids'] ?? []))); ?>
              <?php if ($acts !== []): ?>
                <ul class="mt-2 flex flex-wrap gap-2">
                  <?php foreach ($acts as $a): ?><li class="tag"><?= icon('ticket', 'size-4') ?><?= e($a['title']) ?></li><?php endforeach; ?>
                </ul>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ol>
        <?php if (!empty($composition['tips'])): ?>
          <h3 class="mt-8 text-xl">Consells</h3>
          <ul class="mt-2 list-disc pl-5 text-ink-soft">
            <?php foreach ((array) $composition['tips'] as $tip): ?><li><?= e($tip) ?></li><?php endforeach; ?>
          </ul>
        <?php endif; ?>
      <?php elseif ($p['compose_status'] === 'failed'): ?>
        <p class="mt-3 text-ink-soft"><?= e($p['reason'] ?? '') ?></p>
        <div class="panel mt-4">
          <p>Ara mateix no s'ha pogut preparar el pla dia a dia.</p>
          <form method="post" action="/propostes/<?= e($p['id']) ?>/composa" class="mt-3">
            <?= csrf_field() ?>
            <button type="submit" class="btn-primary"><?= icon('refresh', 'size-4') ?>Torna-ho a provar</button>
          </form>
        </div>
      <?php else: ?>
        <p class="mt-3 text-ink-soft"><?= e($p['reason'] ?? '') ?></p>
        <?= $view->partial('proposals._progress', ['url' => '/propostes/' . (int) $p['id'] . '/estat',
            'status' => ['progress' => 50, 'label' => 'Preparant el pla dia a dia'], 'heading' => 'Preparant el pla dia a dia']) ?>
      <?php endif; ?>
    </section>

    <section class="mt-10" aria-labelledby="allotjament">
      <h2 id="allotjament" class="section-title">On dormir</h2>
      <?php if ($byKind['lodging'] === []): ?>
        <p class="mt-3 text-ink-soft">No s'han trobat allotjaments per a aquestes dates.</p>
      <?php else: ?>
        <ul class="mt-3 grid gap-3">
          <?php foreach ($byKind['lodging'] as $l): ?>
            <?php $isRec = (int) $l['id'] === $recommendedId; $d = $l['data']; ?>
            <li class="panel<?= $isRec ? ' border-accent-btn' : '' ?>">
              <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                  <p class="kicker"><?= e($lodgingTypes[$d['kind'] ?? ''] ?? 'Allotjament') ?><?= $isRec ? ' · Recomanat' : '' ?></p>
                  <h3 class="mt-1 text-lg font-semibold"><?= e($l['title']) ?></h3>
                  <ul class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-ink-soft">
                    <?php if (!empty($d['rating'])): ?><li class="flex items-center gap-1"><?= icon('star', 'size-4') ?><?= e(number_format((float) $d['rating'], 1, ',', '')) ?><?= !empty($d['reviews']) ? ' (' . e($d['reviews']) . ' opinions)' : '' ?></li><?php endif; ?>
                    <?php if (!empty($d['price_per_night_cents'])): ?><li><?= e(format_eur((int) $d['price_per_night_cents'])) ?> / nit</li><?php endif; ?>
                    <?php if (!empty($d['free_cancellation'])): ?><li class="flex items-center gap-1"><?= icon('check', 'size-4') ?>Cancel·lació gratuïta</li><?php endif; ?>
                  </ul>
                  <?php if ($isRec && !empty($composition['lodging']['reason'])): ?><p class="mt-2 text-sm"><?= e($composition['lodging']['reason']) ?></p><?php endif; ?>
                </div>
                <div class="text-right">
                  <p class="font-display text-2xl font-semibold"><?= e($priceLine($l)) ?></p>
                  <p class="text-xs text-ink-soft"><?= $l['price_kind'] === 'consulted' ? 'Consultat el ' . e(format_datetime($l['consulted_at'])) : 'Preu estimat' ?></p>
                </div>
              </div>
              <?php if ($l['booking_url']): ?>
                <a href="<?= e($l['booking_url']) ?>" rel="noopener noreferrer" target="_blank" class="btn-ghost mt-3 text-sm"><?= icon('external-link', 'size-4') ?>Mira-ho al proveïdor<span class="sr-only"> (<?= e($l['title']) ?>, s'obre en una pestanya nova)</span></a>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>

    <section class="mt-10" aria-labelledby="activitats">
      <h2 id="activitats" class="section-title">Activitats per a la seva edat</h2>
      <?php if ($byKind['activity'] === []): ?>
        <p class="mt-3 text-ink-soft">No s'han trobat activitats a la zona.</p>
      <?php else: ?>
        <ul class="mt-3 grid gap-2 sm:grid-cols-2">
          <?php foreach ($byKind['activity'] as $a): ?>
            <li class="panel py-3">
              <p class="font-semibold"><?php if ($a['booking_url']): ?><a href="<?= e($a['booking_url']) ?>" rel="noopener" target="_blank"><?= e($a['title']) ?></a><?php else: ?><?= e($a['title']) ?><?php endif; ?></p>
              <p class="text-sm text-ink-soft">
                <?= !empty($a['data']['is_free']) ? 'Gratuïta' : 'De pagament' ?>
                <?php if (!empty($a['data']['duration_min'])): ?> · uns <?= e(ProposalPresenter::minutes((int) $a['data']['duration_min'])) ?><?php endif; ?>
              </p>
            </li>
          <?php endforeach; ?>
        </ul>
        <p class="mt-2 text-xs text-ink-soft">Dades de llocs: <?= e($byKind['activity'][0]['data']['attribution'] ?? '© OpenStreetMap contributors (ODbL)') ?></p>
      <?php endif; ?>
    </section>

    <section class="mt-10" aria-labelledby="compartir" x-data="modal" data-open="<?= field_error('target') ? '1' : '0' ?>">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 id="compartir" class="section-title">Compartir amb altres famílies</h2>
        <?php if ($isAdmin && $shareTargets !== [] && $p['status'] !== 'discarded'): ?>
          <button type="button" class="btn-primary" @click="show"><?= icon('share', 'size-4') ?>Comparteix</button>
        <?php endif; ?>
      </div>
      <?php if ($origin !== null): ?>
        <p class="mt-2 text-sm text-ink-soft">És una còpia d'una proposta compartida per <?= e($origin) ?>, recalculada amb les vostres dades.</p>
      <?php endif; ?>
      <?php if ($shares === []): ?>
        <p class="mt-3 text-ink-soft">
          No l'heu compartida amb ningú.
          <?php if (!$isAdmin): ?>Només els administradors de la família la poden compartir.<?php endif; ?>
        </p>
      <?php else: ?>
        <ul class="mt-4 grid gap-4">
          <?php foreach ($shares as $sh): ?>
            <li class="panel" id="fil-<?= e($sh['id']) ?>">
              <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                  <p class="kicker">Compartida amb</p>
                  <h3 class="mt-1 text-lg font-semibold"><?= e($sh['target_family_id'] === null ? 'Totes les famílies' : $sh['target_name']) ?></h3>
                  <p class="text-sm text-ink-soft">
                    Poden veure-la<?= $sh['can_clone'] ? ', clonar-la' : '' ?><?= $sh['can_comment'] ? ' i comentar-la' : '' ?>.
                  </p>
                </div>
                <?php if ($isAdmin): ?>
                  <form method="post" action="/comparticions/<?= e($sh['id']) ?>/revoca" x-data="confirmSubmit"
                    data-message="Vols deixar de compartir-la? L'altra família hi perdrà l'accés de seguida." @submit="confirm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="back" value="<?= e($self) ?>">
                    <button type="submit" class="btn-ghost text-sm"><?= icon('x', 'size-4') ?>Deixa de compartir<span class="sr-only"> amb <?= e($sh['target_name'] ?? 'totes les famílies') ?></span></button>
                  </form>
                <?php endif; ?>
              </div>
              <h4 class="mt-4 text-base font-semibold">Comentaris</h4>
              <?= $view->partial('sharing._thread', ['thread' => $sh['thread'], 'shareId' => $sh['id'], 'canPost' => true, 'back' => $self . '#fil-' . $sh['id']]) ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>

      <?php if ($isAdmin && $shareTargets !== []): ?>
        <dialog x-ref="dialog" class="m-auto w-[min(32rem,calc(100%-2rem))] rounded-card border border-line bg-surface p-0 text-ink backdrop:bg-black/50" aria-labelledby="titol-compartir">
          <form method="post" action="<?= e($self) ?>/comparteix" class="grid gap-4 p-6">
            <?= csrf_field() ?>
            <div class="flex items-start justify-between gap-3">
              <h2 id="titol-compartir" class="text-xl">Comparteix <em><?= e($p['destination_name']) ?></em></h2>
              <button type="button" class="btn-ghost w-11 shrink-0 px-0" @click="hide" aria-label="Tanca"><?= icon('x', 'size-5') ?></button>
            </div>
            <?= $view->partial('components.select', ['name' => 'target', 'label' => 'Amb quina família', 'required' => true, 'empty' => 'Tria una família',
                'options' => ['totes' => 'Totes les famílies'] + $shareTargets]) ?>
            <fieldset class="fieldset">
              <legend class="field-label">Què hi poden fer, a més de veure-la</legend>
              <label class="check"><input type="checkbox" name="can_clone" value="1" checked> Clonar-la i recalcular-la per a la seva família</label>
              <label class="check"><input type="checkbox" name="can_comment" value="1" checked> Comentar-la</label>
            </fieldset>
            <p class="text-sm text-ink-soft">Veuran la destinació, la durada, el transport, els allotjaments, les activitats i els vostres preus com a referència. Mai les dates, els viatgers, les edats, el calendari ni el pressupost.</p>
            <div class="flex flex-wrap gap-2">
              <button type="submit" class="btn-primary"><?= icon('share', 'size-4') ?>Comparteix</button>
              <button type="button" class="btn-ghost" @click="hide">Cancel·la</button>
            </div>
          </form>
        </dialog>
      <?php endif; ?>
    </section>
  </div>

  <aside class="grid content-start gap-6">
    <section class="panel" aria-labelledby="preu">
      <h2 id="preu" class="text-xl">Desglossament del preu</h2>
      <dl class="mt-3 grid gap-3 text-sm">
        <?php foreach ($included as $it): ?>
          <div class="flex items-start justify-between gap-3">
            <dt class="min-w-0">
              <span class="flex items-center gap-1 font-semibold"><?= icon($it['kind'] === 'transport' ? (ProposalPresenter::MODE_ICONS[$it['data']['mode'] ?? ''] ?? 'route-2') : 'bed', 'size-4 shrink-0') ?><?= e($it['title']) ?></span>
              <span class="block">
                <?php if ($it['price_kind'] === 'consulted'): ?>Consultat el <?= e(format_datetime($it['consulted_at'])) ?>
                <?php else: ?>Estimat<?= !empty($it['data']['method']) ? ': ' . e($it['data']['method']) : '' ?><?php endif; ?>
              </span>
              <?php if ($it['kind'] === 'transport' && $it['booking_url']): ?><a href="<?= e($it['booking_url']) ?>" rel="noopener noreferrer" target="_blank" class="inline-flex min-h-11 items-center gap-1">Mira-ho al proveïdor<?= icon('external-link', 'size-4') ?></a><?php endif; ?>
            </dt>
            <dd class="shrink-0 font-semibold"><?= e($priceLine($it)) ?></dd>
          </div>
        <?php endforeach; ?>
      </dl>
      <div class="mt-4 flex items-end justify-between border-t border-line pt-3">
        <p class="text-sm text-ink-soft">Total<?= $p['total_is_estimate'] ? ' estimat' : '' ?></p>
        <p class="font-display text-3xl font-semibold"><?= e(format_eur((int) $p['total_cents'])) ?></p>
      </div>
      <p class="mt-2 text-xs text-ink-soft">Inclou el trajecte i l'allotjament recomanat; les alternatives tenen el preu a «On dormir». Àpats no inclosos. No reservem ni cobrem res: els enllaços porten a la web del proveïdor.</p>
    </section>

    <?php if ($breakdown !== []): ?>
      <section class="panel" aria-labelledby="encaix">
        <h2 id="encaix" class="text-xl">Encaix: <?= e($p['score']) ?>%</h2>
        <ul class="mt-3 grid gap-3 text-sm">
          <?php foreach ($breakdown as $b): ?>
            <li>
              <div class="flex justify-between gap-2"><span><?= e($b['label']) ?></span><span class="font-semibold"><?= (int) round($b['value'] * 100) ?>%</span></div>
              <progress class="progress-bar mt-1 h-2" max="100" value="<?= (int) round($b['value'] * 100) ?>" aria-label="<?= e($b['label']) ?>"></progress>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>
  </aside>
</div>
