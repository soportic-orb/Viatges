<?php
/**
 * Equipatge inclòs a la tarifa d'un vol (0.19.0), en etiquetes.
 *
 * @var list<array<string, mixed>> $baggage Oferta `baggage` (NuiteeFlightProvider::baggage)
 */
use App\Services\Booking\FlightExtras;

?>
<?php if ($baggage !== []): ?>
  <ul class="flex flex-wrap gap-2" aria-label="<?= e(t('Equipatge inclòs')) ?>">
    <?php foreach ($baggage as $bag): ?><li class="tag"><?= icon('luggage', 'size-4') ?><?= e(FlightExtras::bagLabel((array) $bag)) ?></li><?php endforeach; ?>
  </ul>
<?php endif; ?>
