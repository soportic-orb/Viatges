<?php /** @var \App\Core\View $view */ $view->extends('emails.layout', ['subject' => $subject]); ?>
<p><?= e(t('Hola, :name:', ['name' => $name])) ?></p>
<?php if (!empty($familyName)): ?>
<p><?= th("T'han afegit a la família :family a Viatges. La trobaràs al selector de família quan entris.", ['family' => '<strong>' . e($familyName) . '</strong>']) ?></p>
<?php endif; ?>
<?php if (!empty($superadmin)): ?>
<p><?= e(t("Ara també tens accés al panell d'administració del sistema.")) ?></p>
<?php endif; ?>
<?= $view->partial('emails.button', ['url' => $url, 'label' => t('Entra a Viatges')]) ?>
