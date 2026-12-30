<?php

declare(strict_types=1);

namespace App\Services\Booking;

use App\Services\Settings\SecretBox;

/**
 * Dades de viatge d'un viatger per reservar (0.18.0, decisió de l'usuari): nom i cognoms tal com consten al
 * document, data de naixement, sexe, nacionalitat, document i, per al titular, correu i telèfon.
 * Es desen xifrades a travelers.travel_doc i només s'envien a Nuitee en el moment de reservar.
 */
final class TravelDocuments
{
    public const PURPOSE = 'travel-doc';

    /** Camps que es desen, en l'ordre del formulari. */
    public const FIELDS = [
        'first_name', 'last_name', 'birth_date', 'gender', 'nationality',
        'doc_type', 'doc_number', 'doc_country', 'doc_expiry', 'email', 'phone_prefix', 'phone',
    ];

    public const DOC_TYPES = ['passport', 'id_card'];

    /**
     * Edat a partir de la qual cal document per volar (0.19.0, decisió de l'usuari): els menors de 14 anys que
     * viatgen amb adults a la mateixa reserva no estan obligats a tenir DNI.
     */
    public const DOCUMENT_AGE = 14;

    /** @return array<string, string> Dades desxifrades (buides si no n'hi ha o no es poden llegir) */
    public static function open(?string $sealed): array
    {
        if ($sealed === null || $sealed === '' || !SecretBox::available()) {
            return [];
        }
        $plain = SecretBox::open($sealed, self::PURPOSE);
        $data = $plain !== null ? json_decode($plain, true) : null;
        return is_array($data) ? array_map('strval', array_intersect_key($data, array_flip(self::FIELDS))) : [];
    }

    /** @param array<string, string> $doc */
    public static function seal(array $doc): string
    {
        $doc = array_filter(array_intersect_key($doc, array_flip(self::FIELDS)), static fn (string $v): bool => $v !== '');
        return SecretBox::seal((string) json_encode($doc, JSON_UNESCAPED_UNICODE), self::PURPOSE);
    }

    /**
     * Neteja i valida les dades d'un viatger que venen d'un formulari. Els camps buits es permeten
     * (es poden completar més tard); el que s'escriu ha de ser vàlid.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $traveler Fila de travelers (per comprovar el mes i l'any dels infants)
     * @return array{0: array<string, string>, 1: array<string, string>} [dades, errors per camp]
     */
    public static function clean(array $input, ?array $traveler = null): array
    {
        $d = [];
        foreach (self::FIELDS as $f) {
            $d[$f] = trim((string) ($input[$f] ?? ''));
        }
        $d['nationality'] = strtoupper($d['nationality']);
        $d['doc_country'] = strtoupper($d['doc_country']);
        $d['doc_number'] = strtoupper(preg_replace('/\s+/', '', $d['doc_number']) ?? '');
        $d['phone'] = preg_replace('/[^0-9]/', '', $d['phone']) ?? '';
        $d['phone_prefix'] = preg_replace('/[^0-9]/', '', $d['phone_prefix']) ?? '';
        $errors = [];
        foreach (['first_name', 'last_name'] as $f) {
            if (mb_strlen($d[$f]) > 60) {
                $errors[$f] = t('Ha de tenir com a màxim :n caràcters.', ['n' => 60]);
            }
        }
        foreach (['birth_date', 'doc_expiry'] as $f) {
            if ($d[$f] !== '' && !self::isDate($d[$f])) {
                $errors[$f] = t('Data no vàlida.');
            }
        }
        if ($d['birth_date'] !== '' && !isset($errors['birth_date'])) {
            if ($d['birth_date'] > date('Y-m-d')) {
                $errors['birth_date'] = t('La data de naixement no pot ser futura.');
            } elseif ($traveler !== null && ($traveler['kind'] ?? null) === 'child'
                && substr($d['birth_date'], 0, 7) !== sprintf('%04d-%02d', (int) $traveler['birth_year'], (int) $traveler['birth_month'])) {
                $errors['birth_date'] = t('No coincideix amb el mes i l\'any de naixement del viatger.');
            }
        }
        if ($d['gender'] !== '' && !in_array($d['gender'], ['M', 'F'], true)) {
            $errors['gender'] = t('Valor no vàlid.');
        }
        foreach (['nationality', 'doc_country'] as $f) {
            if ($d[$f] !== '' && preg_match('/^[A-Z]{2}$/', $d[$f]) !== 1) {
                $errors[$f] = t('Escriviu el codi de país de 2 lletres (ES, FR…).');
            }
        }
        if ($d['doc_type'] !== '' && !in_array($d['doc_type'], self::DOC_TYPES, true)) {
            $errors['doc_type'] = t('Valor no vàlid.');
        }
        if ($d['doc_number'] !== '' && preg_match('/^[A-Z0-9]{4,20}$/', $d['doc_number']) !== 1) {
            $errors['doc_number'] = t('Número de document no vàlid.');
        }
        if ($d['email'] !== '' && filter_var($d['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = t('Correu no vàlid.');
        }
        if ($d['phone'] !== '' && (strlen($d['phone']) < 6 || strlen($d['phone']) > 15)) {
            $errors['phone'] = t('Telèfon no vàlid.');
        }
        if ($d['phone_prefix'] !== '' && strlen($d['phone_prefix']) > 4) {
            $errors['phone_prefix'] = t('Prefix no vàlid.');
        }
        return [$d, $errors];
    }

    /**
     * Camps que falten per reservar un vol. El document (tipus, número, país i caducitat) no cal per als menors
     * de 14 anys el dia de sortida ($age); si s'escriu, s'envia igualment.
     *
     * @param array<string, string> $doc
     * @return list<string>
     */
    public static function missingForFlight(array $doc, bool $documentRequired, ?int $age = null): array
    {
        $need = ['first_name', 'last_name', 'birth_date', 'gender', 'nationality'];
        if ($documentRequired && ($age === null || $age >= self::DOCUMENT_AGE)) {
            $need = array_merge($need, ['doc_type', 'doc_number', 'doc_country', 'doc_expiry']);
        }
        return array_values(array_filter($need, static fn (string $f): bool => ($doc[$f] ?? '') === ''));
    }

    /** Edat en una data (anys complerts), o null si no hi ha data de naixement. */
    public static function ageAt(array $doc, string $date): ?int
    {
        if (!self::isDate($doc['birth_date'] ?? '')) {
            return null;
        }
        return (new \DateTimeImmutable($doc['birth_date']))->diff(new \DateTimeImmutable($date))->y;
    }

    private static function isDate(string $value): bool
    {
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $dt !== false && $dt->format('Y-m-d') === $value;
    }
}
