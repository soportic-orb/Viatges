<?php /** @var \App\Core\View $view */ $view->extends('emails.layout', ['subject' => $subject]); ?>
<p><?= e(t('Hola, :name:', ['name' => $name])) ?></p>
<p><?= th("L'allotjament recomanat del viatge a :destination (:start – :end), :lodging, ja no apareix disponible per a aquestes dates.", [
    'destination' => '<strong>' . e($destination) . '</strong>',
    'start' => e(format_date((string) $startsOn, false)),
    'end' => e(format_date((string) $endsOn, false)),
    'lodging' => '<strong>' . e($lodging) . '</strong>',
]) ?></p>
<p><?= e(t("A la proposta hi trobaràs les altres opcions d'allotjament amb els preus actualitzats.")) ?></p>
<?= $view->partial('emails.button', ['url' => $url, 'label' => t('Mira la proposta')]) ?>
<p style="font-size:13px;color:#5B6066;"><?= e(t('Reps aquest avís perquè vigiles aquesta proposta. Pots deixar de vigilar-la des de «Guardats».')) ?></p>
