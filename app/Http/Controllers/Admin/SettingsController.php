<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Core\Auth;
use App\Core\Db;
use App\Core\Mailer;
use App\Core\Request;
use App\Core\Response;
use App\Http\Controllers\Controller;
use App\Services\AuditLog;
use App\Services\Settings\KeyChecker;
use App\Services\Settings\SecretBox;
use App\Services\Settings\SettingsStore;

/**
 * Configuració del superadmin: claus d'API, mode de cada proveïdor (simulat o real) i servidor SMTP.
 * Els secrets es desen xifrats i mai es tornen a mostrar; desar demana la contrasenya.
 */
final class SettingsController extends Controller
{
    private const BACK = '/admin/configuracio';

    /** GET /admin/configuracio */
    public function index(Request $request): Response
    {
        SettingsStore::apply();
        $fields = [];
        foreach (SettingsStore::FIELDS as $field => $def) {
            $fields[$field] = [
                'type' => $def['type'],
                'source' => SettingsStore::source($field),
                // Els secrets no surten mai de la BD cap a la vista.
                'value' => $def['type'] === 'secret' ? null : (string) SettingsStore::value($field),
            ];
        }
        return $this->view('admin.settings', [
            'fields' => $fields,
            'canEncrypt' => SecretBox::available(),
            'checks' => array_keys(KeyChecker::SERVICES),
            'myEmail' => (string) (Auth::user()['email'] ?? ''),
        ]);
    }

    /** POST /admin/configuracio */
    public function update(Request $request): Response
    {
        SettingsStore::apply();
        $input = $request->all();
        $old = array_diff_key($input, array_flip(['password', '_token']));
        foreach (SettingsStore::FIELDS as $field => $def) {
            if ($def['type'] === 'secret') {
                unset($old[$field]);
            }
        }
        $errors = $this->validate($input);
        $user = Auth::user();
        if (!password_verify((string) ($input['password'] ?? ''), (string) ($user['password_hash'] ?? ''))) {
            $errors['password'] = t('La contrasenya no és correcta.');
        }
        if ($errors !== []) {
            return $this->invalid(self::BACK, $errors, $old);
        }
        $values = [];
        foreach (SettingsStore::FIELDS as $field => $def) {
            if (isset($input[$field]) && is_string($input[$field])) {
                $values[$field] = $def['type'] === 'secret' ? trim($input[$field]) : $input[$field];
            }
        }
        $clear = array_values(array_filter(array_keys(SettingsStore::FIELDS), static fn (string $f): bool => ($input['clear_' . $f] ?? '') === '1'));
        $changed = (new SettingsStore())->save($values, $clear);
        if (array_intersect($changed, ['openverse_client_id', 'openverse_client_secret']) !== []) {
            // El token d'Openverse desat era de les credencials anteriors.
            Db::query("DELETE FROM settings WHERE `key` = 'openverse_token'");
        }
        if ($changed === []) {
            return $this->redirect(self::BACK, t('No hi havia cap canvi.'));
        }
        // Només els noms dels camps: mai els valors.
        AuditLog::record('settings.updated', 'settings', null, ['fields' => $changed]);
        return $this->redirect(self::BACK, t('S\'ha desat la configuració.'));
    }

    /** POST /admin/configuracio/prova-correu */
    public function testMail(Request $request): Response
    {
        SettingsStore::apply();
        $user = Auth::user();
        $ok = Mailer::send((string) $user['email'], 'Correu de prova de Viatges', 'settings-test', ['name' => (string) $user['name']],
            (string) ($user['locale'] ?? 'ca'));
        AuditLog::record('settings.mail_test', 'settings', null, ['ok' => $ok]);
        if (!$ok) {
            return $this->redirect(self::BACK . '#correu', t('No s\'ha pogut enviar el correu de prova: :error', ['error' => Mailer::lastError() ?? t('error desconegut')]));
        }
        return $this->redirect(self::BACK . '#correu', (string) SettingsStore::value('mail_host') === ''
            ? t('No hi ha servidor SMTP: el correu de prova s\'ha escrit al registre (storage/logs/mail-*.log).')
            : t('Correu de prova enviat a :email. Comprova la safata d\'entrada (i el correu brossa).', ['email' => (string) $user['email']]));
    }

    /** POST /admin/configuracio/prova/{service} */
    public function testKey(Request $request): Response
    {
        $service = (string) $request->param('service');
        if (!isset(KeyChecker::SERVICES[$service])) {
            $this->notFound();
        }
        SettingsStore::apply();
        $result = (new KeyChecker())->check($service);
        AuditLog::record('settings.key_test', 'settings', null, ['service' => $service, 'ok' => $result['ok']]);
        return $this->redirect(self::BACK . '#servei-' . $service, $result['message']);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    private function validate(array $input): array
    {
        $errors = [];
        foreach (SettingsStore::FIELDS as $field => $def) {
            $value = $input[$field] ?? null;
            if ($value === null) {
                continue;
            }
            if (!is_string($value)) {
                $errors[$field] = t('Valor no vàlid.');
                continue;
            }
            $value = trim($value);
            $error = match ($def['type']) {
                'mode' => in_array($value, ['mock', 'real'], true) ? null : t('Tria simulat o real.'),
                'secret' => match (true) {
                    $value === '' => null,
                    !SecretBox::available() => t('Cal definir APP_KEY al .env per desar claus.'),
                    mb_strlen($value) > 500 || preg_match('/\s/', $value) === 1 => t('La clau no pot tenir espais ni més de 500 caràcters.'),
                    default => null,
                },
                'port' => $value === '' || (ctype_digit($value) && (int) $value >= 1 && (int) $value <= 65535) ? null : t('Ha de ser un port entre 1 i 65535.'),
                'encryption' => in_array($value, ['tls', 'ssl', 'none'], true) ? null : t('Tria un tipus de xifratge.'),
                'email' => $value === '' || filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? null : t('Ha de ser una adreça de correu.'),
                default => mb_strlen($value) > 190 ? t('Massa llarg (190 caràcters com a màxim).') : null,
            };
            if ($error !== null) {
                $errors[$field] = $error;
            }
        }
        return $errors;
    }
}
