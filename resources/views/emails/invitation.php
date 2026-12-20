<?php /** @var \App\Core\View $view */ $view->extends('emails.layout', ['subject' => $subject]); ?>
<p><?= e(t('Hola,')) ?></p>
<?php if (!empty($familyName)): ?>
<p><?= th("T'han convidat a unir-te a la família :family a Viatges, l'assessor de viatges familiar.", ['family' => '<strong>' . e($familyName) . '</strong>']) ?></p>
<?php else: ?>
<p><?= e(t("T'han convidat a Viatges com a administrador/a del sistema.")) ?></p>
<?php endif; ?>
<p><?= e(t('Per crear el compte, només cal que triïs el teu nom i una contrasenya:')) ?></p>
<?= $view->partial('emails.button', ['url' => $url, 'label' => t('Accepta la invitació')]) ?>
<p><?= e(t("L'enllaç és d'un sol ús i caduca d'aquí a :hours hores.", ['hours' => $hours])) ?></p>
