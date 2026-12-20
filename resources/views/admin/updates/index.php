<?php
/** @var \App\Core\View $view */
/** @var string $version */
/** @var string|null $current */
/** @var list<string> $tags */
/** @var string|null $gitError */
/** @var list<array<string, mixed>> $log */
/** @var array<string, mixed>|null $job */
$view->extends('admin.layout', ['title' => t('Actualitzacions')]);
$newer = array_values(array_filter($tags, fn (string $t): bool => version_compare(ltrim($t, 'v'), $version, '>')));
$statusLabel = ['success' => t('Correcta'), 'rolled_back' => t('Rollback'), 'failed' => t('Fallida'), 'running' => t('En curs')];
$jobRunning = $job !== null && in_array($job['status'], ['pending', 'running'], true);
?>
<h1 class="text-4xl"><em><?= e(t('Actualitzacions')) ?></em></h1>
<p class="mt-2 text-ink-soft"><?= th('Versió instal·lada: :version', ['version' => '<strong class="text-ink">' . e($version) . '</strong>']) ?><?= $current ? ' · ' . e(t('referència git :ref', ['ref' => $current])) : '' ?></p>

<?php if ($jobRunning): ?>
  <section class="on-dark mt-6 rounded-card bg-dark p-5 text-on-dark" aria-live="polite">
    <p class="kicker"><?= e($job['status'] === 'pending' ? t('Actualització programada') : t('Actualització en curs')) ?></p>
    <p class="mt-2"><?= e($job['progress_label'] ?? t('Esperant el worker (cron de cada minut)…')) ?></p>
    <p class="mt-3 text-sm text-on-dark-soft"><?= e(t('Recarrega la pàgina per veure el progrés. Durant l\'actualització el web mostra una pàgina de manteniment.')) ?></p>
  </section>
<?php elseif ($job !== null && $job['status'] === 'failed'): ?>
  <section class="mt-6 rounded-card border border-line bg-surface p-5">
    <p class="kicker"><?= e(t('Última actualització des del panell')) ?></p>
    <p class="mt-2 font-semibold text-danger"><?= e(t('Ha fallat')) ?></p>
    <p class="mt-1 text-sm text-ink-soft"><?= e($job['error']) ?></p>
  </section>
<?php endif; ?>

<section class="card mt-6 p-5" aria-labelledby="noves">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <h2 id="noves" class="text-2xl"><?= e(t('Versions disponibles')) ?></h2>
    <a href="/admin/actualitzacions?cerca=1" class="btn-ghost"><?= icon('refresh', 'size-4') ?><?= e(t('Cerca versions noves')) ?></a>
  </div>
  <?php if ($gitError): ?>
    <p class="mt-3 text-danger"><?= e(t('No s\'ha pogut consultar git: :error', ['error' => $gitError])) ?></p>
  <?php elseif ($newer === []): ?>
    <p class="mt-3 text-ink-soft"><?= e(t('No hi ha cap versió més nova que la instal·lada.')) ?></p>
  <?php else: ?>
    <form method="post" action="/admin/actualitzacions" class="mt-4 grid max-w-xl gap-4" novalidate>
      <?= csrf_field() ?>
      <div>
        <label class="field-label" for="camp-ref"><?= e(t('Versió')) ?></label>
        <select class="field-select" id="camp-ref" name="ref">
          <?php foreach ($newer as $t): ?><option value="<?= e($t) ?>"<?= old('ref') === $t ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
        </select>
        <?php if ($err = field_error('ref')): ?><p class="field-error"><?= e($err) ?></p><?php endif; ?>
      </div>
      <?= $view->partial('components.field', ['name' => 'password', 'label' => t('Confirma amb la teva contrasenya'), 'type' => 'password', 'autocomplete' => 'current-password', 'required' => true]) ?>
      <p class="text-sm text-ink-soft"><?= e(t('Es farà una còpia de la base de dades abans de començar. Si alguna cosa falla, es tornarà automàticament a la versió actual.')) ?></p>
      <div><button type="submit" class="btn-primary"<?= $jobRunning ? ' disabled' : '' ?>><?= icon('refresh', 'size-4') ?><?= e(t('Actualitza')) ?></button></div>
    </form>
  <?php endif; ?>
</section>

<section class="mt-8" aria-labelledby="historial">
  <h2 id="historial" class="text-2xl"><?= e(t('Historial')) ?></h2>
  <div class="table-wrap mt-4">
    <table class="table">
      <thead><tr><th scope="col"><?= e(t('Inici')) ?></th><th scope="col"><?= e(t('De → a')) ?></th><th scope="col"><?= e(t('Resultat')) ?></th><th scope="col"><?= e(t('Detall')) ?></th></tr></thead>
      <tbody>
        <?php foreach ($log as $l): ?>
          <tr>
            <td class="whitespace-nowrap"><?= e(format_datetime((string) $l['started_at'])) ?></td>
            <td class="whitespace-nowrap"><?= e($l['from_ref']) ?> → <?= e($l['to_ref']) ?></td>
            <td><span class="<?= $l['status'] === 'success' ? 'pill-ok' : 'pill-off' ?>"><?= e($statusLabel[$l['status']] ?? $l['status']) ?></span></td>
            <td class="text-ink-soft">
              <?php if ($l['error']): ?><?= e($l['error']) ?><?php endif; ?>
              <?php if ($l['steps']): ?>
                <details class="mt-1"><summary class="cursor-pointer"><?= e(t('Passos')) ?></summary>
                  <ol class="mt-2 list-decimal pl-5">
                    <?php foreach ((array) json_decode((string) $l['steps'], true) as $s): ?>
                      <li><?= e(($s['ok'] ? '' : t('ERROR:') . ' ') . $s['step'] . ($s['detail'] !== '' ? ' — ' . $s['detail'] : '')) ?></li>
                    <?php endforeach; ?>
                  </ol>
                </details>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if ($log === []): ?><tr><td colspan="4" class="text-ink-soft"><?= e(t('Encara no s\'ha fet cap actualització.')) ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
