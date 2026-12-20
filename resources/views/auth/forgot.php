<?php /** @var \App\Core\View $view */ $view->extends('layouts.guest', ['title' => t('Recuperar la contrasenya')]); ?>
<h1 class="text-3xl"><?= th('Recupera la :em', ['em' => '<em>' . e(t('contrasenya')) . '</em>']) ?></h1>
<p class="mt-2 text-ink-soft"><?= e(t("T'enviarem un enllaç per triar-ne una de nova.")) ?></p>
<form method="post" action="/contrasenya/oblidada" class="mt-6 grid gap-4" novalidate>
  <?= csrf_field() ?>
  <?= $view->partial('components.field', ['name' => 'email', 'label' => t('Correu'), 'type' => 'email', 'autocomplete' => 'email', 'required' => true]) ?>
  <button type="submit" class="btn-primary w-full"><?= e(t("Envia l'enllaç")) ?></button>
</form>
<p class="mt-6 text-center text-sm"><a href="/entrar"><?= e(t("Torna a l'inici de sessió")) ?></a></p>
