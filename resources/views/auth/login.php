<?php /** @var \App\Core\View $view */ $view->extends('layouts.guest', ['title' => t('Entrar')]); ?>
<h1 class="text-3xl"><?= th('Hola de :em', ['em' => '<em>' . e(t('nou')) . '</em>']) ?></h1>
<p class="mt-2 text-ink-soft"><?= e(t('Entra per veure les propostes de la teva família.')) ?></p>
<?php if (!empty($accountDeleted)): ?>
  <p class="panel mt-4" role="status"><?= e(t('La família i el teu compte s\'han esborrat. Gràcies per haver fet servir Viatges.')) ?></p>
<?php endif; ?>
<form method="post" action="/entrar" class="mt-6 grid gap-4" novalidate>
  <?= csrf_field() ?>
  <?= $view->partial('components.field', ['name' => 'email', 'label' => t('Correu'), 'type' => 'email', 'autocomplete' => 'username', 'required' => true]) ?>
  <?= $view->partial('components.field', ['name' => 'password', 'label' => t('Contrasenya'), 'type' => 'password', 'autocomplete' => 'current-password', 'required' => true]) ?>
  <button type="submit" class="btn-primary w-full"><?= e(t('Entrar')) ?></button>
</form>
<p class="mt-6 text-center text-sm"><a href="/contrasenya/oblidada"><?= e(t('Has oblidat la contrasenya?')) ?></a></p>
