<?php /** @var \App\Core\View $view */ $view->extends('emails.layout', ['subject' => $subject]); ?>
<p><?= e(t('Hola, :name:', ['name' => $name])) ?></p>
<p><?= th(':owner ha compartit amb la vostra família una proposta de viatge: :destination:nights.', [
    'owner' => '<strong>' . e($ownerName) . '</strong>',
    'destination' => '<strong>' . e($destination) . '</strong>',
    'nights' => $nights > 0 ? ' (' . e(tn(':n nit', ':n nits', (int) $nights)) . ')' : '',
]) ?></p>
<?php if (!empty($canClone)): ?><p><?= e(t("Si us agrada, la podeu adaptar a les vostres dates: es recalculen el transport, l'allotjament i les activitats per a la vostra família.")) ?></p><?php endif; ?>
<?= $view->partial('emails.button', ['url' => $url, 'label' => t('Mira la proposta')]) ?>
