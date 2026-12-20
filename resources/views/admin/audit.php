<?php
/** @var \App\Core\View $view */
/** @var list<array<string, mixed>> $entries */
$view->extends('admin.layout', ['title' => t('Registre d\'activitat')]);
?>
<h1 class="text-4xl"><?= th('Registre d\':em', ['em' => '<em>' . e(t('activitat')) . '</em>']) ?></h1>
<p class="mt-2 text-ink-soft"><?= e(t('Accions sensibles: usuaris, rols, famílies, invitacions i actualitzacions. Últimes 200.')) ?></p>
<div class="table-wrap mt-6">
  <table class="table">
    <thead><tr><th scope="col"><?= e(t('Quan')) ?></th><th scope="col"><?= e(t('Qui')) ?></th><th scope="col"><?= e(t('Acció')) ?></th><th scope="col"><?= e(t('Família')) ?></th><th scope="col"><?= e(t('Detall')) ?></th></tr></thead>
    <tbody>
      <?php foreach ($entries as $a): ?>
        <tr>
          <td class="whitespace-nowrap"><?= e(format_datetime((string) $a['created_at'])) ?></td>
          <td><?= e($a['user_name'] ?? t('sistema')) ?></td>
          <td><code><?= e($a['action']) ?></code></td>
          <td><?= e($a['family_name'] ?? '') ?></td>
          <td class="text-ink-soft"><?= e(trim(($a['target_type'] ?? '') . ' ' . ($a['target_id'] ?? '') . ' ' . ($a['meta'] ?? ''))) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if ($entries === []): ?><tr><td colspan="5" class="text-ink-soft"><?= e(t('Encara no hi ha activitat.')) ?></td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
