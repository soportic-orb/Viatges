<?php /** @var \App\Core\View $view */ $view->extends('emails.layout', ['subject' => $subject]); ?>
<p>Hola,</p>
<?php if (!empty($familyName)): ?>
<p>T'han convidat a unir-te a la família <strong><?= e($familyName) ?></strong> a Viatges, l'assessor de viatges familiar.</p>
<?php else: ?>
<p>T'han convidat a Viatges com a administrador/a del sistema.</p>
<?php endif; ?>
<p>Per crear el compte, només cal que triïs el teu nom i una contrasenya:</p>
<?= $view->partial('emails.button', ['url' => $url, 'label' => 'Accepta la invitació']) ?>
<p>L'enllaç és d'un sol ús i caduca d'aquí a <?= e($hours) ?> hores.</p>
