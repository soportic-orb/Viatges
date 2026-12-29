<?php
/**
 * Trams d'un vol (anada o tornada).
 *
 * @var list<array<string, mixed>> $legs
 * @var string $label
 */
?>
<?php if ($legs !== []): ?>
  <div>
    <p class="text-sm font-semibold"><?= e($label) ?></p>
    <ul class="mt-1 grid gap-1 text-sm">
      <?php foreach ($legs as $l): ?>
        <li><?= e(trim(substr((string) ($l['departs_at'] ?? ''), 11, 5) . ' ' . ($l['from'] ?? '') . ' → ' . substr((string) ($l['arrives_at'] ?? ''), 11, 5) . ' ' . ($l['to'] ?? ''))) ?>
          <?php $day = substr((string) ($l['departs_at'] ?? ''), 0, 10); ?>
          <span class="text-ink-soft"><?= e(trim(($day !== '' ? format_date($day, false) : '') . ' · ' . ($l['flight_number'] ?? ''), ' ·')) ?></span></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>
