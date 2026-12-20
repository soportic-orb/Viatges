<?php /** @var \App\Core\View $view */ /** @var string $subject */ ?>
<!DOCTYPE html>
<html lang="<?= e(\App\Core\Lang::locale()) ?>">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= e($subject) ?></title></head>
<body style="margin:0;background:#F7F8F9;font-family:Arial,Helvetica,sans-serif;color:#26292C;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F7F8F9;padding:24px 12px;">
    <tr><td align="center">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#FFFFFF;border:1px solid #E0E3E6;border-radius:18px;border-top:4px solid #009FE3;">
        <tr><td style="padding:28px 28px 8px;font-family:Georgia,serif;font-size:22px;font-weight:bold;">Viatges<div style="font-family:Arial,sans-serif;font-size:13px;font-weight:normal;color:#5B6066;"><?= e(t('en família')) ?></div></td></tr>
        <tr><td style="padding:8px 28px 28px;font-size:16px;line-height:1.55;">
          <?= $view->section('content') ?>
        </td></tr>
      </table>
      <p style="font-size:12px;color:#5B6066;margin-top:16px;"><?= e(t('Has rebut aquest correu perquè algú ha fet servir aquesta adreça a Viatges. Si no esperaves aquest missatge, pots ignorar-lo.')) ?></p>
    </td></tr>
  </table>
</body>
</html>
