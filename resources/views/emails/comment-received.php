<?php /** @var \App\Core\View $view */ $view->extends('emails.layout', ['subject' => $subject]); ?>
<p>Hola, <?= e($name) ?>:</p>
<p><strong><?= e($authorName) ?></strong> ha comentat la proposta compartida <strong><?= e($destination) ?></strong>:</p>
<blockquote style="margin:12px 0;padding:10px 14px;border-left:4px solid #009FE3;background:#F7F8F9;"><?= nl2br(e($excerpt)) ?></blockquote>
<?= $view->partial('emails.button', ['url' => $url, 'label' => 'Respon']) ?>
