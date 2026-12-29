<?php
/**
 * Configuració de serveis externs i correu. Els secrets mai es mostren: només el seu estat.
 *
 * @var \App\Core\View $view
 * @var array<string, array{type: string, source: string, value: ?string}> $fields
 * @var bool $canEncrypt
 * @var list<string> $checks
 * @var string $myEmail
 */
$view->extends('admin.layout', ['title' => t('Configuració')]);

$sourceLabel = [
    'panel' => t('Desada al panell'),
    'env' => t('Del fitxer .env'),
    'none' => t('Sense configurar'),
    'unreadable' => t('Il·legible: torna-la a introduir'),
];
$services = [
    'ai' => ['title' => 'Claude', 'kicker' => t('Intel·ligència artificial'), 'help' => t('Redacta els plans i les escapades. Sense clau, es fa servir el text simulat.'), 'mode' => 'ai_mode', 'fields' => ['ai_key' => t('Clau de l\'API')], 'check' => 'claude'],
    'liteapi' => ['title' => 'Nuitee (LiteAPI)', 'kicker' => t('Vols, hotels i reserves'), 'help' => t('Preus de vols i d\'hotels i reserves. El pagament el fa cada persona al formulari de Nuitee. Amb una clau de proves (sand_…) no es cobra res.'), 'mode' => ['flights_mode' => t('Mode dels vols'), 'hotels_mode' => t('Mode dels hotels'), 'availability_mode' => t('Mode de la disponibilitat'), 'booking_mode' => t('Mode de les reserves')], 'fields' => ['liteapi_key' => t('Clau de l\'API')], 'check' => 'liteapi'],
    'serpapi' => ['title' => 'SerpApi', 'kicker' => t('Alternativa per a vols i hotels'), 'help' => t('Només si al .env hi ha PROVIDER_FLIGHTS=serpapi o PROVIDER_HOTELS=serpapi (Google Flights i Google Hotels, sense reserves).'), 'mode' => null, 'fields' => ['serpapi_key' => t('Clau de l\'API')], 'check' => 'serpapi'],
    'ors' => ['title' => 'OpenRouteService', 'kicker' => t('Rutes en cotxe'), 'help' => t('Distàncies i temps de conducció.'), 'mode' => 'routes_mode', 'fields' => ['ors_key' => t('Clau de l\'API')], 'check' => 'ors'],
    'unsplash' => ['title' => 'Unsplash', 'kicker' => t('Fotos'), 'help' => t('Fotos dels destins. La clau mai arriba al navegador.'), 'mode' => 'photos_mode', 'fields' => ['unsplash_key' => t('Clau d\'accés (Access Key)'), 'unsplash_app_name' => t('Nom de l\'aplicació (per a l\'atribució)')], 'check' => 'unsplash'],
    'openverse' => ['title' => 'Openverse', 'kicker' => t('Fotos de reserva'), 'help' => t('Opcional: sense credencials s\'accedeix de manera anònima, amb límits més baixos.'), 'mode' => null, 'fields' => ['openverse_client_id' => t('Identificador de client'), 'openverse_client_secret' => t('Secret de client')], 'check' => 'openverse'],
    'free' => ['title' => t('Serveis sense clau'), 'kicker' => t('Dades obertes'), 'help' => t('Carburants (Ministeri), llocs (OpenStreetMap), Wikipedia, Wikidata i Nominatim no necessiten clau.'), 'mode' => ['fuel_mode' => t('Mode dels carburants'), 'places_mode' => t('Mode dels llocs'), 'wiki_mode' => t('Mode de Wikipedia'), 'wikimedia_mode' => t('Mode de Wikidata i Viquipèdia (activitats)'), 'geocoder_mode' => t('Mode de Nominatim (poblacions)')], 'fields' => [], 'check' => null],
];
$modeLabels = ['mock' => t('Simulat (dades de prova)'), 'real' => t('Real')];

/** Selector de mode simulat / real. */
$modeSelect = static function (string $name, string $label) use ($fields, $modeLabels): string {
    $current = (string) old($name, $fields[$name]['value'] ?? 'mock');
    if ($current === '') {
        // Sense mode propi (Wikidata i Nominatim): segueix el dels llocs.
        $current = (string) ($fields['places_mode']['value'] ?? 'mock');
    }
    $id = 'camp-' . $name;
    $html = '<div><label class="field-label" for="' . e($id) . '">' . e($label) . '</label>'
        . '<select class="field-select" id="' . e($id) . '" name="' . e($name) . '">';
    foreach ($modeLabels as $value => $text) {
        $html .= '<option value="' . e($value) . '"' . ($current === $value ? ' selected' : '') . '>' . e($text) . '</option>';
    }
    $html .= '</select>';
    if ($err = field_error($name)) {
        $html .= '<p class="field-error">' . e($err) . '</p>';
    }
    return $html . '</div>';
};
?>
<h1 class="text-4xl"><em><?= e(t('Configuració')) ?></em></h1>
<p class="mt-2 max-w-2xl text-ink-soft"><?= e(t('Claus dels serveis externs i servidor de correu. El que es desa aquí té prioritat sobre el fitxer .env; si deixes un camp buit, es manté el valor actual. Les claus es desen xifrades i no es tornen a mostrar mai.')) ?></p>

<?php if (!$canEncrypt): ?>
  <p class="mt-4 rounded-card border border-line bg-surface p-4 text-danger" role="alert"><?= e(t('Falta APP_KEY al fitxer .env: no es poden desar claus fins que s\'hi defineixi.')) ?></p>
<?php endif; ?>

<form method="post" action="/admin/configuracio" class="mt-6 grid gap-6" novalidate autocomplete="off">
  <?= csrf_field() ?>

  <?php foreach ($services as $key => $s): ?>
    <section class="card p-5" id="servei-<?= e((string) ($s['check'] ?? $key)) ?>" aria-labelledby="titol-<?= e($key) ?>">
      <p class="kicker"><?= e($s['kicker']) ?></p>
      <h2 id="titol-<?= e($key) ?>" class="mt-1 text-2xl"><?= e($s['title']) ?></h2>
      <p class="mt-1 text-sm text-ink-soft"><?= e($s['help']) ?></p>
      <div class="mt-4 grid gap-4 md:grid-cols-2">
        <?php if (is_string($s['mode'])): ?>
          <?= $modeSelect($s['mode'], t('Mode')) ?>
        <?php elseif (is_array($s['mode'])): ?>
          <?php foreach ($s['mode'] as $name => $label): ?><?= $modeSelect($name, $label) ?><?php endforeach; ?>
        <?php endif; ?>
        <?php foreach ($s['fields'] as $name => $label): $f = $fields[$name]; ?>
          <?php if ($f['type'] === 'secret'): $id = 'camp-' . $name; $err = field_error($name); ?>
            <div>
              <label class="field-label" for="<?= e($id) ?>"><?= e($label) ?></label>
              <input class="field-input" id="<?= e($id) ?>" name="<?= e($name) ?>" type="password" autocomplete="new-password" spellcheck="false"
                aria-describedby="<?= e($id) ?>-estat<?= $err ? ' ' . e($id) . '-error' : '' ?>"<?= $err ? ' aria-invalid="true"' : '' ?>
                placeholder="<?= e($f['source'] === 'none' ? '' : t('Deixa-ho buit per mantenir-la')) ?>">
              <p class="field-help" id="<?= e($id) ?>-estat">
                <span class="<?= in_array($f['source'], ['panel', 'env'], true) ? 'pill-ok' : 'pill-off' ?>"><?= e($sourceLabel[$f['source']]) ?></span>
              </p>
              <?php if ($err): ?><p class="field-error" id="<?= e($id) ?>-error"><?= e($err) ?></p><?php endif; ?>
              <?php if (in_array($f['source'], ['panel', 'unreadable'], true)): ?>
                <div class="check mt-2">
                  <input type="checkbox" id="clear_<?= e($name) ?>" name="clear_<?= e($name) ?>" value="1">
                  <label for="clear_<?= e($name) ?>"><?= e(t('Esborra la del panell (es tornarà a fer servir la del .env)')) ?></label>
                </div>
              <?php endif; ?>
            </div>
          <?php else: ?>
            <?= $view->partial('components.field', ['name' => $name, 'label' => $label, 'value' => (string) old($name, $f['value'])]) ?>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
      <?php if ($s['check'] !== null): ?>
        <div class="mt-4 flex flex-wrap items-center gap-3">
          <button type="submit" class="btn-ghost" formaction="/admin/configuracio/prova/<?= e($s['check']) ?>" formnovalidate><?= icon('check', 'size-4') ?><?= e(t('Prova la clau desada')) ?></button>
          <p class="text-sm text-ink-soft"><?= e(t('Fa una crida mínima al servei, que compta a la quota. Desa abans els canvis.')) ?></p>
        </div>
      <?php endif; ?>
    </section>
  <?php endforeach; ?>

  <section class="card p-5" id="correu" aria-labelledby="titol-correu">
    <p class="kicker"><?= e(t('Correu')) ?></p>
    <h2 id="titol-correu" class="mt-1 text-2xl"><?= e(t('Servidor SMTP')) ?></h2>
    <p class="mt-1 text-sm text-ink-soft"><?= e(t('Invitacions, restabliment de contrasenyes, avisos de preus i comparticions. Sense servidor, els correus s\'escriuen al registre.')) ?></p>
    <div class="mt-4 grid gap-4 md:grid-cols-2">
      <?= $view->partial('components.field', ['name' => 'mail_host', 'label' => t('Servidor'), 'value' => (string) old('mail_host', $fields['mail_host']['value'])]) ?>
      <?= $view->partial('components.field', ['name' => 'mail_port', 'label' => t('Port'), 'type' => 'number', 'value' => (string) old('mail_port', $fields['mail_port']['value'])]) ?>
      <div>
        <label class="field-label" for="camp-mail_encryption"><?= e(t('Xifratge')) ?></label>
        <?php $enc = (string) old('mail_encryption', $fields['mail_encryption']['value'] ?: 'tls'); ?>
        <select class="field-select" id="camp-mail_encryption" name="mail_encryption">
          <?php foreach (['tls' => t('STARTTLS (port 587)'), 'ssl' => t('SSL/TLS (port 465)'), 'none' => t('Cap')] as $v => $l): ?>
            <option value="<?= e($v) ?>"<?= $enc === $v ? ' selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if ($err = field_error('mail_encryption')): ?><p class="field-error"><?= e($err) ?></p><?php endif; ?>
      </div>
      <?= $view->partial('components.field', ['name' => 'mail_username', 'label' => t('Usuari'), 'value' => (string) old('mail_username', $fields['mail_username']['value'])]) ?>
      <?php $f = $fields['mail_password']; $err = field_error('mail_password'); ?>
      <div>
        <label class="field-label" for="camp-mail_password"><?= e(t('Contrasenya del servidor')) ?></label>
        <input class="field-input" id="camp-mail_password" name="mail_password" type="password" autocomplete="new-password"
          aria-describedby="camp-mail_password-estat<?= $err ? ' camp-mail_password-error' : '' ?>"<?= $err ? ' aria-invalid="true"' : '' ?>
          placeholder="<?= e($f['source'] === 'none' ? '' : t('Deixa-ho buit per mantenir-la')) ?>">
        <p class="field-help" id="camp-mail_password-estat"><span class="<?= in_array($f['source'], ['panel', 'env'], true) ? 'pill-ok' : 'pill-off' ?>"><?= e($sourceLabel[$f['source']]) ?></span></p>
        <?php if ($err): ?><p class="field-error" id="camp-mail_password-error"><?= e($err) ?></p><?php endif; ?>
        <?php if (in_array($f['source'], ['panel', 'unreadable'], true)): ?>
          <div class="check mt-2">
            <input type="checkbox" id="clear_mail_password" name="clear_mail_password" value="1">
            <label for="clear_mail_password"><?= e(t('Esborra la del panell (es tornarà a fer servir la del .env)')) ?></label>
          </div>
        <?php endif; ?>
      </div>
      <?= $view->partial('components.field', ['name' => 'mail_from_address', 'label' => t('Adreça del remitent'), 'type' => 'email', 'value' => (string) old('mail_from_address', $fields['mail_from_address']['value'])]) ?>
      <?= $view->partial('components.field', ['name' => 'mail_from_name', 'label' => t('Nom del remitent'), 'value' => (string) old('mail_from_name', $fields['mail_from_name']['value'])]) ?>
    </div>
    <div class="mt-4 flex flex-wrap items-center gap-3">
      <button type="submit" class="btn-ghost" formaction="/admin/configuracio/prova-correu" formnovalidate><?= icon('mail', 'size-4') ?><?= e(t('Envia un correu de prova')) ?></button>
      <p class="text-sm text-ink-soft"><?= e(t('S\'enviarà a :email amb la configuració desada.', ['email' => $myEmail])) ?></p>
    </div>
  </section>

  <section class="card p-5" aria-labelledby="titol-desa">
    <h2 id="titol-desa" class="text-2xl"><?= e(t('Desa els canvis')) ?></h2>
    <div class="mt-4 grid max-w-xl gap-4">
      <?= $view->partial('components.field', ['name' => 'password', 'label' => t('Confirma amb la teva contrasenya'), 'type' => 'password', 'autocomplete' => 'current-password', 'required' => true]) ?>
      <div><button type="submit" class="btn-primary"><?= icon('check', 'size-4') ?><?= e(t('Desa la configuració')) ?></button></div>
    </div>
  </section>
</form>
