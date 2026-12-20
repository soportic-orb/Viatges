<?php /** @var \App\Core\View $view */ $view->extends('emails.layout', ['subject' => $subject]); ?>
<p>Hola, <?= e($name) ?>:</p>
<p>L'allotjament recomanat del viatge a <strong><?= e($destination) ?></strong> (<?= e(format_date((string) $startsOn, false)) ?> – <?= e(format_date((string) $endsOn, false)) ?>), <strong><?= e($lodging) ?></strong>, ja no apareix disponible per a aquestes dates.</p>
<p>A la proposta hi trobaràs les altres opcions d'allotjament amb els preus actualitzats.</p>
<?= $view->partial('emails.button', ['url' => $url, 'label' => 'Mira la proposta']) ?>
<p style="font-size:13px;color:#5B6066;">Reps aquest avís perquè vigiles aquesta proposta. Pots deixar de vigilar-la des de «Guardats».</p>
