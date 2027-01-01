<?php
/**
 * Modal «Hi estic treballant…» (0.19.3): es mostra mentre s'envia un formulari o es carrega una pàgina que
 * triga (public/assets/js/ui.js). Amb Esc s'amaga, però l'acció continua.
 */
?>
<div id="busy" class="busy-overlay" hidden>
  <div class="busy-box" role="alertdialog" aria-modal="true" aria-labelledby="busy-text" tabindex="-1">
    <p id="busy-text" class="font-display text-xl font-semibold"><?= e(t('Hi estic treballant…')) ?></p>
    <span class="busy-dots" aria-hidden="true"><span></span><span></span><span></span></span>
  </div>
</div>
