<?php /** @var \App\Core\View $view */ $view->extends('emails.layout', ['subject' => $subject]); ?>
<p>Hola, <?= e($name) ?>:</p>
<p>Hem rebut una petició per restablir la contrasenya del teu compte de Viatges.</p>
<?= $view->partial('emails.button', ['url' => $url, 'label' => 'Tria una contrasenya nova']) ?>
<p>L'enllaç caduca d'aquí a <?= e($minutes) ?> minuts. Si no ho has demanat tu, pots ignorar aquest correu: la contrasenya no canviarà.</p>
