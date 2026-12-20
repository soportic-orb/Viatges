<?php

declare(strict_types=1);

namespace App\Services\Engine;

use App\Core\Config;
use App\Repositories\DestinationPhotoRepository;

/**
 * Prepara les dades d'una proposta per a les vistes (targeta i detail).
 */
final class ProposalPresenter
{
    public const MODE_ICONS = ['plane' => 'plane', 'train' => 'train', 'car' => 'car', 'campervan' => 'caravan', 'bus' => 'route-2', 'ferry' => 'route-2'];

    public static function modeLabel(string $mode): string
    {
        return (string) (Config::get('catalog.transport_modes', [])[$mode] ?? $mode);
    }

    public static function dates(array $p): string
    {
        $start = (string) $p['starts_on'];
        $end = (string) $p['ends_on'];
        $nights = (int) (new \DateTimeImmutable($start))->diff(new \DateTimeImmutable($end))->days;
        return format_date($start, false) . ($start !== $end ? ' – ' . format_date($end, false) : '')
            . ' · ' . $nights . ($nights === 1 ? ' nit' : ' nits');
    }

    public static function minutes(?int $minutes): string
    {
        if ($minutes === null) {
            return '';
        }
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;
        return $h > 0 ? sprintf('%d h %02d min', $h, $m) : $m . ' min';
    }

    /**
     * @param array<string, mixed> $p Fila de proposals
     * @param list<array<string, mixed>> $items Línies (forProposal)
     * @return array<string, mixed> Dades per a components.proposal-card
     */
    public static function card(array $p, array $items): array
    {
        $lodging = array_values(array_filter($items, static fn (array $i): bool => $i['kind'] === 'lodging'));
        $activities = count(array_filter($items, static fn (array $i): bool => $i['kind'] === 'activity'));
        $mode = (string) $p['transport_mode'];
        return [
            'id' => (int) $p['id'],
            'url' => '/propostes/' . (int) $p['id'],
            'name' => (string) $p['destination_name'],
            'kicker' => ($p['kind'] === 'trip' ? 'Viatge' : 'Escapada') . ' · ' . strtoupper((string) $p['country']),
            'dates' => self::dates($p),
            'fit' => (int) $p['score'],
            'transport' => self::modeLabel($mode) . ($p['travel_minutes'] !== null ? ' · ' . self::minutes((int) $p['travel_minutes']) : ''),
            'transport_icon' => self::MODE_ICONS[$mode] ?? 'route-2',
            'lodging' => $lodging !== [] ? (string) $lodging[0]['title'] : 'Allotjament',
            'activities' => $activities,
            'total_cents' => (int) $p['total_cents'],
            'is_estimate' => (bool) $p['total_is_estimate'],
            'delta_cents' => (int) ($p['price_delta_cents'] ?? 0),
            'campervan' => $mode === 'campervan',
            'kind' => (string) $p['kind'],
            'status' => (string) $p['status'],
            'reason' => (string) ($p['reason'] ?? ''),
            'photo' => $p['photo_id'] !== null ? (new DestinationPhotoRepository())->find((int) $p['photo_id']) : null,
        ];
    }
}
