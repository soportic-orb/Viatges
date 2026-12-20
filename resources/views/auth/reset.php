<?php /** @var \App\Core\View $view */ /** @var string $token */ $view->extends('layouts.guest', ['title' => 'Nova contrasenya']); ?>
<h1 class="text-3xl">Tria una <em>contrasenya</em> nova</h1>
<form method="post" action="/contrasenya/restablir/<?= e(rawurlencode($token)) ?>" class="mt-6 grid gap-4" novalidate>
  <?= csrf_field() ?>
  <?= $view->partial('components.field', ['name' => 'password', 'label' => 'Contrasenya nova', 'type' => 'password', 'autocomplete' => 'new-password', 'required' => true, 'help' => 'Com a mínim 10 caràcters. Una frase llarga és més segura i fàcil de recordar.']) ?>
  <?= $view->partial('components.field', ['name' => 'password_confirmation', 'label' => 'Repeteix la contrasenya', 'type' => 'password', 'autocomplete' => 'new-password', 'required' => true]) ?>
  <button type="submit" class="btn-primary w-full">Desa la contrasenya</button>
</form>
