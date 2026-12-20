<?php
/** @var \App\Core\View $view */
/** @var list<array<string, mixed>> $entries */
$view->extends('admin.layout', ['title' => 'Registre d\'activitat']);
?>
<h1 class="text-4xl">Registre d'<em>activitat</em></h1>
<p class="mt-2 text-ink-soft">Accions sensibles: usuaris, rols, famílies, invitacions i actualitzacions. Últimes 200.</p>
<div class="table-wrap mt-6">
  <table class="table">
    <thead><tr><th scope="col">Quan</th><th scope="col">Qui</th><th scope="col">Acció</th><th scope="col">Família</th><th scope="col">Detall</th></tr></thead>
    <tbody>
      <?php foreach ($entries as $a): ?>
        <tr>
          <td class="whitespace-nowrap"><?= e(format_datetime((string) $a['created_at'])) ?></td>
          <td><?= e($a['user_name'] ?? 'sistema') ?></td>
          <td><code><?= e($a['action']) ?></code></td>
          <td><?= e($a['family_name'] ?? '') ?></td>
          <td class="text-ink-soft"><?= e(trim(($a['target_type'] ?? '') . ' ' . ($a['target_id'] ?? '') . ' ' . ($a['meta'] ?? ''))) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if ($entries === []): ?><tr><td colspan="5" class="text-ink-soft">Encara no hi ha activitat.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
