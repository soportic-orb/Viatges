<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed> $family */
/** @var list<array<string, mixed>> $members */
$view->extends('admin.layout', ['title' => $family['name']]);
?>
<div class="flex flex-wrap items-end justify-between gap-4">
  <div>
    <p class="kicker"><?= e((int) $family['is_active'] === 1 ? t('Família') : t('Família · desactivada')) ?></p>
    <h1 class="mt-1 text-4xl"><?= e($family['name']) ?></h1>
  </div>
  <div class="flex gap-2">
    <a href="/admin/invitacions?familia=<?= e($family['id']) ?>" class="btn-primary"><?= icon('bell', 'size-4') ?><?= e(t('Convida algú')) ?></a>
    <a href="/admin/families/<?= e($family['id']) ?>/edita" class="btn-ghost"><?= e(t('Edita')) ?></a>
  </div>
</div>
<p class="mt-3 max-w-2xl text-sm text-ink-soft"><?= e(t('Com a superadmin només veus els comptes i els rols. El calendari, les propostes i la resta de dades de la família són privades.')) ?></p>
<div class="table-wrap mt-6">
  <table class="table">
    <thead><tr><th scope="col"><?= e(t('Nom')) ?></th><th scope="col"><?= e(t('Correu')) ?></th><th scope="col"><?= e(t('Rol')) ?></th><th scope="col"><span class="sr-only"><?= e(t('Accions')) ?></span></th></tr></thead>
    <tbody>
      <?php foreach ($members as $m): ?>
        <tr>
          <td class="font-semibold"><a href="/admin/usuaris/<?= e($m['id']) ?>"><?= e($m['name']) ?></a></td>
          <td><?= e($m['email']) ?></td>
          <td><?= e($m['role'] === 'family_admin' ? t('Administrador/a') : t('Membre')) ?></td>
          <td>
            <form method="post" action="/admin/families/<?= e($family['id']) ?>/membres/<?= e($m['id']) ?>" class="flex flex-wrap justify-end gap-2">
              <?= csrf_field() ?>
              <?php if ($m['role'] === 'family_admin'): ?>
                <button class="btn-ghost" name="action" value="member"><?= e(t('Fes-lo membre')) ?></button>
              <?php else: ?>
                <button class="btn-ghost" name="action" value="family_admin"><?= e(t('Fes-lo administrador/a')) ?></button>
              <?php endif; ?>
              <button class="btn-ghost" name="action" value="remove"><?= e(t('Treu de la família')) ?></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if ($members === []): ?><tr><td colspan="4" class="text-ink-soft"><?= e(t('Cap membre encara. Convida l\'administrador/a de la família.')) ?></td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
