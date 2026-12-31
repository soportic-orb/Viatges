<?php
/** @var \App\Core\View $view */
/** @var int $days */
/** @var list<int> $options */
/** @var list<array{time: string, channel: string, level: string, message: string}> $entries */
/** @var list<array{time: string, type: string, attempts: int, error: string}> $jobs */
/** @var list<array{time: string, provider: string, endpoint: string, model: ?string, status: string, error: string}> $providers */
$view->extends('admin.layout', ['title' => t('Registre d\'errors')]);
?>
<h1 class="text-4xl"><em><?= e(t('Registre d\'errors')) ?></em></h1>
<p class="mt-2 max-w-3xl text-ink-soft"><?= e(t('Avisos i errors del sistema: fitxers de registre, feines de la cua i crides als proveïdors. L\'exportació treu els correus, les IP i les claus, i es pot adjuntar a una consulta de suport.')) ?></p>

<div class="mt-6 flex flex-wrap items-end justify-between gap-4">
  <form method="get" action="/admin/errors" class="flex flex-wrap items-end gap-3">
    <div>
      <label class="field-label" for="dies"><?= e(t('Període')) ?></label>
      <select id="dies" name="dies" class="field-select w-auto">
        <?php foreach ($options as $n): ?>
          <option value="<?= e($n) ?>"<?= $n === $days ? ' selected' : '' ?>><?= e(tn('Últim dia', 'Últims :n dies', $n)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn-ghost"><?= e(t('Mostra')) ?></button>
  </form>
  <form method="post" action="/admin/errors/exporta" data-no-busy>
    <?= csrf_field() ?>
    <input type="hidden" name="dies" value="<?= e($days) ?>">
    <button type="submit" class="btn-primary"><?= icon('arrow-down-right', 'size-4') ?><?= e(t('Exporta el registre')) ?></button>
  </form>
</div>

<section class="mt-8" aria-labelledby="registre-fitxers">
  <h2 id="registre-fitxers" class="text-2xl"><?= e(t('Registre')) ?></h2>
  <div class="table-wrap mt-4">
    <table class="table">
      <thead><tr><th scope="col"><?= e(t('Hora')) ?></th><th scope="col"><?= e(t('Origen')) ?></th><th scope="col"><?= e(t('Missatge')) ?></th></tr></thead>
      <tbody>
        <?php foreach ($entries as $row): ?>
          <tr>
            <td class="whitespace-nowrap"><?= e($row['time']) ?></td>
            <td class="whitespace-nowrap"><?= e($row['channel'] . ' · ' . $row['level']) ?></td>
            <td class="break-all font-mono text-sm"><?= e($row['message']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if ($entries === []): ?><tr><td colspan="3" class="text-ink-soft"><?= e(t('Cap avís ni error en aquest període.')) ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="mt-8" aria-labelledby="registre-feines">
  <h2 id="registre-feines" class="text-2xl"><?= e(t('Feines amb error')) ?></h2>
  <div class="table-wrap mt-4">
    <table class="table">
      <thead><tr><th scope="col"><?= e(t('Hora (UTC)')) ?></th><th scope="col"><?= e(t('Feina')) ?></th><th scope="col"><?= e(t('Intents')) ?></th><th scope="col"><?= e(t('Error')) ?></th></tr></thead>
      <tbody>
        <?php foreach ($jobs as $row): ?>
          <tr>
            <td class="whitespace-nowrap"><?= e($row['time']) ?></td>
            <td class="whitespace-nowrap font-mono text-sm"><?= e($row['type']) ?></td>
            <td><?= e($row['attempts']) ?></td>
            <td class="break-all font-mono text-sm"><?= e($row['error']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if ($jobs === []): ?><tr><td colspan="4" class="text-ink-soft"><?= e(t('Cap feina amb error en aquest període.')) ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="mt-8" aria-labelledby="registre-proveidors">
  <h2 id="registre-proveidors" class="text-2xl"><?= e(t('Proveïdors amb error')) ?></h2>
  <div class="table-wrap mt-4">
    <table class="table">
      <thead><tr><th scope="col"><?= e(t('Hora (UTC)')) ?></th><th scope="col"><?= e(t('Servei')) ?></th><th scope="col"><?= e(t('Estat')) ?></th><th scope="col"><?= e(t('Error')) ?></th></tr></thead>
      <tbody>
        <?php foreach ($providers as $row): ?>
          <tr>
            <td class="whitespace-nowrap"><?= e($row['time']) ?></td>
            <td class="font-mono text-sm"><?= e($row['provider'] . '/' . $row['endpoint'] . ($row['model'] !== null ? ' (' . $row['model'] . ')' : '')) ?></td>
            <td><?= e($row['status'] === 'quota' ? t('Sense quota') : t('Error')) ?></td>
            <td class="break-all font-mono text-sm"><?= e($row['error']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if ($providers === []): ?><tr><td colspan="4" class="text-ink-soft"><?= e(t('Cap crida amb error en aquest període.')) ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
