<?php
/** @var \App\Core\View $view */
/** @var string $token */
/** @var array<string, mixed> $invitation */
/** @var bool $existing */
$view->extends('layouts.guest', ['title' => 'Invitació']);
?>
<p class="kicker">Invitació</p>
<h1 class="mt-1 text-3xl">
  <?php if (!empty($invitation['family_name'])): ?>
    Uneix-te a la família <em><?= e($invitation['family_name']) ?></em>
  <?php else: ?>
    Crea el teu <em>compte</em>
  <?php endif; ?>
</h1>
<?php if ($existing): ?>
  <p class="mt-2 text-ink-soft">Ja tens un compte amb <strong class="text-ink"><?= e($invitation['email']) ?></strong>. Escriu-ne la contrasenya per confirmar que vols unir-te a la família.</p>
  <form method="post" action="/invitacio/<?= e(rawurlencode($token)) ?>" class="mt-6 grid gap-4" novalidate>
    <?= csrf_field() ?>
    <?= $view->partial('components.field', ['name' => 'password', 'label' => 'Contrasenya', 'type' => 'password', 'autocomplete' => 'current-password', 'required' => true]) ?>
    <button type="submit" class="btn-primary w-full">Uneix-me a la família</button>
  </form>
  <p class="mt-4 text-sm text-ink-soft">Si no vols unir-t'hi, no cal que facis res: la invitació caducarà sola.</p>
<?php else: ?>
  <p class="mt-2 text-ink-soft">Compte per a <strong class="text-ink"><?= e($invitation['email']) ?></strong>.</p>
  <form method="post" action="/invitacio/<?= e(rawurlencode($token)) ?>" class="mt-6 grid gap-4" novalidate>
    <?= csrf_field() ?>
    <?= $view->partial('components.field', ['name' => 'name', 'label' => 'Com et dius?', 'autocomplete' => 'given-name', 'required' => true]) ?>
    <?= $view->partial('components.field', ['name' => 'password', 'label' => 'Contrasenya', 'type' => 'password', 'autocomplete' => 'new-password', 'required' => true, 'help' => 'Com a mínim 10 caràcters.']) ?>
    <?= $view->partial('components.field', ['name' => 'password_confirmation', 'label' => 'Repeteix la contrasenya', 'type' => 'password', 'autocomplete' => 'new-password', 'required' => true]) ?>
    <button type="submit" class="btn-primary w-full">Crea el compte</button>
  </form>
<?php endif; ?>
