<?php /** @var \App\Core\View $view */ $view->extends('emails.layout', ['subject' => $subject]); ?>
<p><?= e(t('Hola, :name:', ['name' => $name])) ?></p>
<p><?= e(t('Hem rebut una petició per restablir la contrasenya del teu compte de Viatges.')) ?></p>
<?= $view->partial('emails.button', ['url' => $url, 'label' => t('Tria una contrasenya nova')]) ?>
<p><?= e(t("L'enllaç caduca d'aquí a :minutes minuts. Si no ho has demanat tu, pots ignorar aquest correu: la contrasenya no canviarà.", ['minutes' => $minutes])) ?></p>
