<?php
/**
 * Una opció d'allotjament de la pàgina de la proposta («On dormir»).
 *
 * @var array<string, mixed> $l Línia d'allotjament (proposal_items)
 * @var int $recommendedId
 * @var array<string, string> $lodgingTypes
 * @var array<string, mixed>|null $composition
 * @var \Closure $priceLine
 * @var bool $canBook La proposta encara es pot reservar (0.18.0)
 * @var string $self
 */
use App\Services\Engine\ProposalPresenter;

?>
<?php $isRec = (int) $l['id'] === $recommendedId; $d = $l['data']; $lTitle = ProposalPresenter::itemTitle($l); ?>
            <li class="panel<?= $isRec ? ' border-accent-btn' : '' ?>">
              <?php $bookUrl = !empty($canBook) && !empty($d['hotel_id']) ? $self . '/hotels/' . rawurlencode((string) $d['hotel_id']) : null; ?>
              <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="flex min-w-0 items-start gap-3">
                <?php if (($thumb = provider_image($d['thumbnail'] ?? null)) !== null): ?>
                  <img src="<?= e($thumb) ?>" alt="" class="size-20 shrink-0 rounded-xl object-cover" loading="lazy" decoding="async" referrerpolicy="no-referrer">
                <?php endif; ?>
                <div class="min-w-0">
                  <p class="kicker"><?= e($lodgingTypes[$d['kind'] ?? ''] ?? t('Allotjament')) ?><?= $isRec ? ' · ' . e(t('Recomanat')) : '' ?></p>
                  <h3 class="mt-1 text-lg font-semibold"><?php if ($bookUrl !== null): ?><a href="<?= e($bookUrl) ?>" class="text-ink hover:text-accent-ink"><?= e($lTitle) ?></a><?php else: ?><?= e($lTitle) ?><?php endif; ?></h3>
                  <ul class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-ink-soft">
                    <?php if (!empty($d['rating'])): ?><li class="flex items-center gap-1"><?= icon('star', 'size-4') ?><?= e(number_format((float) $d['rating'], 1, ',', '')) ?><?= !empty($d['reviews']) ? ' (' . e(tn(':n opinió', ':n opinions', (int) $d['reviews'])) . ')' : '' ?></li><?php endif; ?>
                    <?php if (!empty($d['price_per_night_cents'])): ?><li><?= e(t(':price / nit', ['price' => format_eur((int) $d['price_per_night_cents'])])) ?></li><?php endif; ?>
                    <?php if (!empty($d['free_cancellation'])): ?><li class="flex items-center gap-1"><?= icon('check', 'size-4') ?><?= e(t('Cancel·lació gratuïta')) ?></li><?php endif; ?>
                  </ul>
                  <?php if ($isRec && !empty($composition['lodging']['reason'])): ?><p class="mt-2 text-sm"><?= e((string) localized($composition['lodging'], 'reason')) ?></p><?php endif; ?>
                </div>
                </div>
                <div class="text-right">
                  <p class="font-display text-2xl font-semibold"><?= e($priceLine($l)) ?></p>
                  <p class="text-xs text-ink-soft"><?= e($l['price_kind'] === 'consulted' ? t('Consultat el :date', ['date' => format_datetime($l['consulted_at'])]) : t('Preu estimat')) ?></p>
                </div>
              </div>
              <?php if ($bookUrl !== null): ?>
                <a href="<?= e($bookUrl) ?>" class="btn-primary mt-3 text-sm"><?= icon('bed', 'size-4') ?><?= e(t('Fotos, habitacions i reserva')) ?><span class="sr-only"> (<?= e($lTitle) ?>)</span></a>
              <?php endif; ?>
              <?php if ($l['booking_url']): ?>
                <a href="<?= e($l['booking_url']) ?>" rel="noopener noreferrer" target="_blank" class="btn-ghost mt-3 text-sm"><?= icon('external-link', 'size-4') ?><?= e(t('Mira-ho al proveïdor')) ?><span class="sr-only"> <?= e(t('(:name, s\'obre en una pestanya nova)', ['name' => $lTitle])) ?></span></a>
              <?php endif; ?>
            </li>
