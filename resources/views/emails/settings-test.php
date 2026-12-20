<?php /** @var \App\Core\View $view */ $view->extends('emails.layout', ['subject' => $subject]); ?>
<p><?= e(t('Hola, :name:', ['name' => $name])) ?></p>
<p><?= e(t('Aquest és un correu de prova enviat des del panell d\'administració de Viatges. Si el reps, la configuració del servidor de correu funciona.')) ?></p>
