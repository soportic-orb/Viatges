<?php
/** @var \App\Core\View $view */
/** @var list<array{name: string, kind: string, size: int, mtime: int}> $backups */
/** @var int $keepDays */
/** @var array<string, mixed>|null $job */
$view->extends('admin.layout', ['title' => t('Còpies de seguretat')]);
$kindLabel = ['daily' => t('Diària'), 'manual' => t('Manual'), 'ota' => t('Abans d\'una actualització')];
$running = $job !== null && in_array($job['status'], ['pending', 'running'], true);
$size = static fn (int $bytes): string => $bytes >= 1048576
    ? t(':n MB', ['n' => number_format($bytes / 1048576, 1, ',', '.')])
    : t(':n KB', ['n' => number_format(max(1, $bytes / 1024), 0, ',', '.')]);
?>
<h1 class="text-4xl"><em><?= e(t('Còpies de seguretat')) ?></em></h1>
<p class="mt-2 max-w-3xl text-ink-soft"><?= e(t('Cada nit a les 2:40 es fa una còpia de la base de dades i es guarden les dels últims :days dies. Les fotos no s\'hi inclouen: es tornen a baixar dels proveïdors si cal.', ['days' => $keepDays])) ?></p>

<section class="card mt-6 p-5" aria-labelledby="ara">
  <h2 id="ara" class="text-2xl"><?= e(t('Fes una còpia ara')) ?></h2>
  <?php if ($running): ?>
    <p class="mt-3" aria-live="polite"><?= e(t('Hi ha una còpia en cua o en curs. Recarrega la pàgina d\'aquí a un minut.')) ?></p>
  <?php else: ?>
    <?php if ($job !== null && $job['status'] === 'failed'): ?>
      <p class="mt-3 text-danger"><?= e(t('L\'última còpia demanada ha fallat: :error', ['error' => (string) $job['error']])) ?></p>
    <?php endif; ?>
    <form method="post" action="/admin/copies" class="mt-4">
      <?= csrf_field() ?>
      <button type="submit" class="btn-primary"><?= icon('refresh', 'size-4') ?><?= e(t('Fes una còpia ara')) ?></button>
    </form>
  <?php endif; ?>
  <p class="mt-4 text-sm text-ink-soft"><?= e(t('Les còpies contenen les dades privades de totes les famílies, per això no es poden descarregar des d\'aquí. Per restaurar-ne una, al servidor: php bin/backup.php --restore=<fitxer>.')) ?></p>
</section>

<section class="mt-8" aria-labelledby="llista">
  <h2 id="llista" class="text-2xl"><?= e(t('Còpies guardades')) ?></h2>
  <div class="table-wrap mt-4">
    <table class="table">
      <thead><tr><th scope="col"><?= e(t('Data')) ?></th><th scope="col"><?= e(t('Tipus')) ?></th><th scope="col"><?= e(t('Mida')) ?></th><th scope="col"><?= e(t('Fitxer')) ?></th></tr></thead>
      <tbody>
        <?php foreach ($backups as $b): ?>
          <tr>
            <td class="whitespace-nowrap"><?= e(format_datetime(gmdate('Y-m-d H:i:s', $b['mtime']))) ?></td>
            <td><?= e($kindLabel[$b['kind']] ?? $b['kind']) ?></td>
            <td class="whitespace-nowrap"><?= e($size($b['size'])) ?></td>
            <td class="break-all font-mono text-sm text-ink-soft"><?= e($b['name']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if ($backups === []): ?><tr><td colspan="4" class="text-ink-soft"><?= e(t('Encara no hi ha cap còpia.')) ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
