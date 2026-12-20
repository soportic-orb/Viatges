<?php
/**
 * Fil de comentaris d'una compartició.
 *
 * @var list<array{id: int, body: string, author: string, mine: bool, own_family: bool, created_at: string}> $thread
 * @var int $shareId
 * @var int|null $threadFamily Família de la conversa (només a la vista de la propietària)
 * @var bool $canPost
 * @var string $back Camí de tornada després d'esborrar un comentari
 * @var string $headingId
 */
?>
<?php if ($thread === []): ?>
  <p class="mt-3 text-sm text-ink-soft"><?= e(t('Encara no hi ha comentaris.')) ?></p>
<?php else: ?>
  <ol class="mt-3 grid gap-3">
    <?php foreach ($thread as $c): ?>
      <li class="rounded-2xl border border-line p-4<?= $c['own_family'] ? ' bg-surface-alt' : ' bg-surface' ?>">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
          <p class="text-sm font-semibold"><?= e($c['author']) ?></p>
          <p class="text-xs text-ink-soft"><?= e(format_datetime($c['created_at'])) ?></p>
        </div>
        <p class="mt-1 whitespace-pre-line"><?= e($c['body']) ?></p>
        <?php if ($c['mine']): ?>
          <form method="post" action="/comentaris/<?= e($c['id']) ?>/esborra" class="mt-2" x-data="confirmSubmit" data-message="<?= e(t('Vols esborrar aquest comentari?')) ?>" @submit="confirm">
            <?= csrf_field() ?>
            <input type="hidden" name="back" value="<?= e($back) ?>">
            <button type="submit" class="btn-ghost text-sm"><?= icon('trash', 'size-4') ?><?= e(t('Esborra el comentari')) ?></button>
          </form>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ol>
<?php endif; ?>
<?php if ($canPost): ?>
  <form method="post" action="/comparticions/<?= e($shareId) ?>/comentaris" class="mt-4">
    <?= csrf_field() ?>
    <?php $family = $threadFamily ?? null; $id = 'comentari-' . $shareId . ($family !== null ? '-' . $family : ''); $err = field_error('body'); ?>
    <?php if ($family !== null): ?><input type="hidden" name="family" value="<?= e($family) ?>"><?php endif; ?>
    <label for="<?= e($id) ?>" class="field-label"><?= e(t('Afegeix un comentari')) ?></label>
    <textarea id="<?= e($id) ?>" name="body" rows="3" maxlength="2000" required class="field-input py-2"
      <?php if ($err): ?>aria-invalid="true" aria-describedby="<?= e($id) ?>-error"<?php endif; ?>><?= e(old('body')) ?></textarea>
    <?php if ($err): ?><p class="field-error" id="<?= e($id) ?>-error"><?= e($err) ?></p><?php endif; ?>
    <button type="submit" class="btn-primary mt-3"><?= icon('mail', 'size-4') ?><?= e(t('Publica')) ?></button>
  </form>
<?php endif; ?>
