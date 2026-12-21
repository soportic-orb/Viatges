<?php
/**
 * Llista de les activitats agendades (calendari de l'inici i pàgina Calendari).
 *
 * @var list<array<string, mixed>> $plans
 * @var string $back Pàgina on tornar després de treure'n una
 * @var string $headingId
 */
?>
<section class="mt-6" aria-labelledby="<?= e($headingId) ?>">
  <h3 id="<?= e($headingId) ?>" class="text-xl"><?= e(t('Activitats agendades')) ?></h3>
  <?php if ($plans === []): ?>
    <p class="mt-2 text-sm text-ink-soft"><?= th('Cap en aquests mesos. Les podeu agendar des d\':link.', ['link' => '<a href="/activitats">' . e(t('Activitats')) . '</a>']) ?></p>
  <?php else: ?>
    <ul class="mt-3 grid gap-2 md:grid-cols-2 xl:grid-cols-3">
      <?php foreach ($plans as $p):
          $href = $p['activity_id'] !== null ? '/activitats/' . (int) $p['activity_id'] : '/mapa?' . http_build_query(['propia' => (int) $p['custom_id']]); ?>
        <li class="flex items-center justify-between gap-2 rounded-card border border-line bg-surface p-3">
          <span class="flex items-start gap-3">
            <span class="cal-activity-dot is-legend mt-1.5" aria-hidden="true"></span>
            <span>
              <span class="block text-sm text-ink-soft"><?= e(format_date((string) $p['planned_on'])) ?><?= $p['starts_at'] !== null ? ' · ' . e(substr((string) $p['starts_at'], 0, 5)) : '' ?></span>
              <a href="<?= e($href) ?>" class="font-semibold"><?= e($p['name'] ?? t('Activitat')) ?></a>
              <?php if (!empty($p['note'])): ?><span class="block text-sm text-ink-soft"><?= e($p['note']) ?></span><?php endif; ?>
            </span>
          </span>
          <form method="post" action="/activitats/agenda/<?= e($p['id']) ?>/esborra">
            <?= csrf_field() ?>
            <input type="hidden" name="back" value="<?= e($back) ?>">
            <button type="submit" class="btn-ghost w-11 px-0" aria-label="<?= e(t('Treu de l\'agenda: :name', ['name' => (string) ($p['name'] ?? '')])) ?>"><?= icon('trash', 'size-4') ?></button>
          </form>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
