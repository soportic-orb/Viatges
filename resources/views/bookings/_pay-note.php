<?php
/** @var string $paymentMode mock|sandbox|live|unavailable */
?>
<p class="flex items-start gap-2 text-sm text-ink-soft">
  <?= icon('info-circle', 'size-4') ?>
  <span><?= e(match ($paymentMode) {
      'mock' => t('Mode simulat: el pagament és una simulació i no es reserva res de debò.'),
      'sandbox' => t('Mode de proves de Nuitee: feu servir la targeta de proves 4242 4242 4242 4242; no es cobra res.'),
      default => t('Pagareu al formulari segur de Nuitee, que és qui us cobra. Viatges no veu ni desa cap targeta.'),
  }) ?></span>
</p>
