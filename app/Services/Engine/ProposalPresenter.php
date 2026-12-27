<?php

declare(strict_types=1);

namespace App\Services\Engine;

use App\Core\Config;
use App\Repositories\DestinationPhotoRepository;
use App\Repositories\Family\ProposalItemRepository;

/**
 * Prepara les dades d'una proposta per a les vistes (targeta i detail).
 */
final class ProposalPresenter
{
    public const MODE_ICONS = ['plane' => 'plane', 'train' => 'train', 'car' => 'car', 'campervan' => 'caravan', 'bus' => 'route-2', 'ferry' => 'route-2'];

    public static function modeLabel(string $mode): string
    {
        return (string) (catalog('transport_modes')[$mode] ?? $mode);
    }

    public static function dates(array $p): string
    {
        $start = (string) $p['starts_on'];
        $end = (string) $p['ends_on'];
        $nights = (int) (new \DateTimeImmutable($start))->diff(new \DateTimeImmutable($end))->days;
        return format_date($start, false) . ($start !== $end ? ' – ' . format_date($end, false) : '')
            . ' · ' . tn(':n nit', ':n nits', $nights);
    }

    public static function minutes(?int $minutes): string
    {
        if ($minutes === null) {
            return '';
        }
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;
        return $h > 0 ? t(':h h :m min', ['h' => $h, 'm' => sprintf('%02d', $m)]) : t(':m min', ['m' => $m]);
    }

    /**
     * Títol d'una línia (proposal_items) en l'idioma actiu. Les línies noves de transport i
     * d'allotjament estimat porten title_key + title_params (el paràmetre «mode» és el codi del mitjà
     * de transport); les antigues només tenen el títol desat en català, que es passa per t().
     *
     * @param array<string, mixed> $item Fila de proposal_items amb `data` descodificat
     */
    public static function itemTitle(array $item): string
    {
        $data = is_array($item['data'] ?? null) ? $item['data'] : [];
        if (!empty($data['title_key']) && is_string($data['title_key'])) {
            return t($data['title_key'], self::params((array) ($data['title_params'] ?? [])));
        }
        return t((string) $item['title']);
    }

    /**
     * Com s'ha estimat el preu d'una línia (o null), en l'idioma actiu. Mateix criteri que itemTitle().
     *
     * @param array<string, mixed> $item
     */
    public static function itemMethod(array $item): ?string
    {
        $data = is_array($item['data'] ?? null) ? $item['data'] : [];
        if (!empty($data['method_key']) && is_string($data['method_key'])) {
            return t($data['method_key'], self::params((array) ($data['method_params'] ?? [])));
        }
        return !empty($data['method']) ? t((string) $data['method']) : null;
    }

    /**
     * Avís o error d'una execució (proposal_runs.notice / error): text font en català, una frase per
     * línia; cada línia es tradueix per separat. Les files antigues (frases unides amb un espai) es
     * tradueixen senceres i, si no hi ha traducció, surten en català.
     */
    public static function runText(?string $stored): string
    {
        $lines = array_filter(array_map('trim', explode("\n", (string) $stored)), static fn (string $l): bool => $l !== '');
        return implode(' ', array_map(static fn (string $l): string => t($l), $lines));
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, scalar|null>
     */
    private static function params(array $params): array
    {
        $out = [];
        foreach ($params as $k => $v) {
            $out[(string) $k] = $k === 'mode' ? self::modeLabel((string) $v) : (is_scalar($v) ? $v : null);
        }
        return $out;
    }

    /**
     * Títol de la proposta: la destinació i, si en té, el tema diferencial («Tarragona · Tarraco romana»).
     * @param array<string, mixed> $p Fila de proposals
     */
    public static function title(array $p): string
    {
        $theme = trim((string) (localized($p, 'theme') ?? ''));
        return (string) $p['destination_name'] . ($theme !== '' ? ' · ' . $theme : '');
    }

    /**
     * Targetes de diverses propostes: carrega les línies i les fotos de totes amb dues consultes.
     *
     * @param list<array<string, mixed>> $proposals
     * @return list<array<string, mixed>>
     */
    public static function cards(array $proposals, ?ProposalItemRepository $items = null): array
    {
        if ($proposals === []) {
            return [];
        }
        $byProposal = ($items ?? new ProposalItemRepository())->forProposals(array_map(static fn (array $p): int => (int) $p['id'], $proposals));
        $photos = (new DestinationPhotoRepository())->forRows($proposals);
        return array_map(static fn (array $p): array => self::card($p, $byProposal[(int) $p['id']] ?? [], $photos), $proposals);
    }

    /**
     * @param array<string, mixed> $p Fila de proposals
     * @param list<array<string, mixed>> $items Línies (forProposal)
     * @param array{byId: array<int, array<string, mixed>>, byKey: array<string, array<string, mixed>>}|null $photos
     *        Fotos ja carregades (DestinationPhotoRepository::forRows); null: es consulta
     * @return array<string, mixed> Dades per a components.proposal-card
     */
    /** Icones de les estacions (època del viatge); els noms són al catàleg `seasons`. */
    public const SEASON_ICONS = ['winter' => 'snowflake', 'spring' => 'flower', 'summer' => 'sun', 'autumn' => 'leaf'];

    /**
     * Estació del viatge (a la data de sortida), amb icona i nom traduït.
     *
     * @param array<string, mixed> $p Fila de proposals
     * @return array{key: string, icon: string, label: string}
     */
    public static function season(array $p): array
    {
        $key = Season::name(new \DateTimeImmutable((string) $p['starts_on']), isset($p['lat']) ? (float) $p['lat'] : null);
        return ['key' => $key, 'icon' => self::SEASON_ICONS[$key], 'label' => (string) (catalog('seasons')[$key] ?? $key)];
    }

    public static function card(array $p, array $items, ?array $photos = null): array
    {
        $lodging = array_values(array_filter($items, static fn (array $i): bool => $i['kind'] === 'lodging'));
        $activities = count(array_filter($items, static fn (array $i): bool => $i['kind'] === 'activity'));
        $mode = (string) $p['transport_mode'];
        return [
            'id' => (int) $p['id'],
            'url' => '/propostes/' . (int) $p['id'],
            'name' => self::title($p),
            'theme' => (string) (localized($p, 'theme') ?? ''),
            'planned' => !empty($p['planned_at']),
            'kicker' => t($p['kind'] === 'trip' ? 'Viatge · :country' : 'Escapada · :country', ['country' => strtoupper((string) $p['country'])]),
            'dates' => self::dates($p),
            'fit' => (int) $p['score'],
            'transport' => self::modeLabel($mode) . ($p['travel_minutes'] !== null ? ' · ' . self::minutes((int) $p['travel_minutes']) : ''),
            'transport_icon' => self::MODE_ICONS[$mode] ?? 'route-2',
            'lodging' => $lodging !== [] ? self::itemTitle($lodging[0]) : t('Allotjament'),
            'activities' => $activities,
            'total_cents' => (int) $p['total_cents'],
            'is_estimate' => (bool) $p['total_is_estimate'],
            'delta_cents' => (int) ($p['price_delta_cents'] ?? 0),
            'campervan' => $mode === 'campervan',
            'kind' => (string) $p['kind'],
            'status' => (string) $p['status'],
            'reason' => (string) localized($p, 'reason'),
            'why_now' => (string) (localized($p, 'why_now') ?? ''),
            'season' => self::season($p),
            'photo' => (new DestinationPhotoRepository())->forRow($p, $photos),
        ];
    }
}
