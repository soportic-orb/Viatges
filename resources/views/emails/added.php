<?php /** @var \App\Core\View $view */ $view->extends('emails.layout', ['subject' => $subject]); ?>
<p>Hola, <?= e($name) ?>:</p>
<?php if (!empty($familyName)): ?>
<p>T'han afegit a la família <strong><?= e($familyName) ?></strong> a Viatges. La trobaràs al selector de família quan entris.</p>
<?php endif; ?>
<?php if (!empty($superadmin)): ?>
<p>Ara també tens accés al panell d'administració del sistema.</p>
<?php endif; ?>
<?= $view->partial('emails.button', ['url' => $url, 'label' => 'Entra a Viatges']) ?>
