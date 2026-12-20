<?php /** @var \App\Core\View $view */ $view->extends('emails.layout', ['subject' => $subject]); ?>
<p>Hola, <?= e($name) ?>:</p>
<p><strong><?= e($ownerName) ?></strong> ha compartit amb la vostra família una proposta de viatge: <strong><?= e($destination) ?></strong><?= $nights > 0 ? ' (' . e($nights) . ' ' . ($nights === 1 ? 'nit' : 'nits') . ')' : '' ?>.</p>
<?php if (!empty($canClone)): ?><p>Si us agrada, la podeu adaptar a les vostres dates: es recalculen el transport, l'allotjament i les activitats per a la vostra família.</p><?php endif; ?>
<?= $view->partial('emails.button', ['url' => $url, 'label' => 'Mira la proposta']) ?>
