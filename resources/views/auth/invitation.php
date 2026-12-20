<?php
/** @var \App\Core\View $view */
/** @var string $token */
/** @var array<string, mixed> $invitation */
/** @var bool $existing */
$view->extends('layouts.guest', ['title' => t('Invitació')]);
?>
<p class="kicker"><?= e(t('Invitació')) ?></p>
<h1 class="mt-1 text-3xl">
  <?php if (!empty($invitation['family_name'])): ?>
    <?= th('Uneix-te a la família :family', ['family' => '<em>' . e($invitation['family_name']) . '</em>']) ?>
  <?php else: ?>
    <?= th('Crea el teu :em', ['em' => '<em>' . e(t('compte')) . '</em>']) ?>
  <?php endif; ?>
</h1>
<?php if ($existing): ?>
  <p class="mt-2 text-ink-soft"><?= th('Ja tens un compte amb :email. Escriu-ne la contrasenya per confirmar que vols unir-te a la família.', ['email' => '<strong class="text-ink">' . e($invitation['email']) . '</strong>']) ?></p>
  <form method="post" action="/invitacio/<?= e(rawurlencode($token)) ?>" class="mt-6 grid gap-4" novalidate>
    <?= csrf_field() ?>
    <?= $view->partial('components.field', ['name' => 'password', 'label' => t('Contrasenya'), 'type' => 'password', 'autocomplete' => 'current-password', 'required' => true]) ?>
    <button type="submit" class="btn-primary w-full"><?= e(t('Uneix-me a la família')) ?></button>
  </form>
  <p class="mt-4 text-sm text-ink-soft"><?= e(t("Si no vols unir-t'hi, no cal que facis res: la invitació caducarà sola.")) ?></p>
<?php else: ?>
  <p class="mt-2 text-ink-soft"><?= th('Compte per a :email.', ['email' => '<strong class="text-ink">' . e($invitation['email']) . '</strong>']) ?></p>
  <form method="post" action="/invitacio/<?= e(rawurlencode($token)) ?>" class="mt-6 grid gap-4" novalidate>
    <?= csrf_field() ?>
    <?= $view->partial('components.field', ['name' => 'name', 'label' => t('Com et dius?'), 'autocomplete' => 'given-name', 'required' => true]) ?>
    <?= $view->partial('components.field', ['name' => 'password', 'label' => t('Contrasenya'), 'type' => 'password', 'autocomplete' => 'new-password', 'required' => true, 'help' => t('Com a mínim 10 caràcters.')]) ?>
    <?= $view->partial('components.field', ['name' => 'password_confirmation', 'label' => t('Repeteix la contrasenya'), 'type' => 'password', 'autocomplete' => 'new-password', 'required' => true]) ?>
    <button type="submit" class="btn-primary w-full"><?= e(t('Crea el compte')) ?></button>
  </form>
<?php endif; ?>
