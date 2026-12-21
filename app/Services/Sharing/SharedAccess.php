<?php

declare(strict_types=1);

namespace App\Services\Sharing;

use App\Core\Db;
use App\Core\FamilyContext;
use App\Services\Engine\ProposalPresenter;

/**
 * Única via per llegir dades d'una altra família (PLAN §2.2). Comprova sempre que la compartició
 * existeix, no està revocada i va dirigida a la família activa (o a totes), i només retorna una
 * projecció pública: mai viatgers, edats, dates exactes, calendari, pressupost ni preferències.
 *
 * Tampoc no hi surten els textos redactats per Claude per a la família propietària (per què, resums
 * dels dies i consells), perquè s'han escrit a partir de les edats dels seus infants.
 */
final class SharedAccess
{
    private const OWNER_NAME = "COALESCE(NULLIF(o.share_display_name, ''), o.name)";

    private function familyId(): int
    {
        return FamilyContext::require()->familyId;
    }

    /** Màxim de comparticions rebudes que es mostren a la safata (les més recents). */
    public const INBOX_LIMIT = 100;

    /**
     * Comparticions que la família activa pot veure (no les seves pròpies).
     *
     * @return list<array<string, mixed>>
     */
    public function inbox(): array
    {
        $rows = Db::all(
            'SELECT s.id AS share_id, s.can_clone, s.can_comment, s.created_at AS shared_at, s.target_family_id, ' . self::OWNER_NAME . " AS owner_name,
                    p.destination_name, p.country, p.kind, p.starts_on, p.ends_on, p.transport_mode,
                    p.total_cents, p.total_is_estimate, p.photo_id
             FROM shares s
             JOIN families o ON o.id = s.family_id AND o.is_active = 1
             JOIN proposals p ON p.id = s.proposal_id AND p.family_id = s.family_id
             WHERE s.revoked_at IS NULL AND s.can_view = 1 AND s.family_id <> ?
               AND (s.target_family_id = ? OR s.target_family_id IS NULL)
             ORDER BY s.created_at DESC, s.id DESC
             LIMIT " . self::INBOX_LIMIT,
            [$this->familyId(), $this->familyId()]
        );
        $photos = (new \App\Repositories\DestinationPhotoRepository())->findMany(array_values(array_filter(array_map(
            static fn (array $r): ?int => $r['photo_id'] !== null ? (int) $r['photo_id'] : null, $rows))));
        return array_map(static fn (array $r): array => self::publicSummary($r, $photos), $rows);
    }

    /**
     * Compartició visible per a la família activa, o null (equival a un 404).
     *
     * @return array<string, mixed>|null
     */
    public function find(int $shareId): ?array
    {
        $row = Db::first(
            'SELECT s.*, ' . self::OWNER_NAME . " AS owner_name
             FROM shares s JOIN families o ON o.id = s.family_id AND o.is_active = 1
             WHERE s.id = ? AND s.revoked_at IS NULL AND s.can_view = 1 AND s.family_id <> ?
               AND (s.target_family_id = ? OR s.target_family_id IS NULL)",
            [$shareId, $this->familyId(), $this->familyId()]
        );
        return $row !== null ? self::shareFields($row) : null;
    }

    /**
     * Compartició activa feta per la família activa (per llegir-ne el fil de comentaris).
     *
     * @return array<string, mixed>|null
     */
    public function findOwned(int $shareId): ?array
    {
        $row = Db::first(
            "SELECT s.*, COALESCE(NULLIF(t.share_display_name, ''), t.name) AS target_name
             FROM shares s LEFT JOIN families t ON t.id = s.target_family_id
             WHERE s.id = ? AND s.family_id = ? AND s.revoked_at IS NULL",
            [$shareId, $this->familyId()]
        );
        return $row !== null ? self::shareFields($row) + ['target_name' => $row['target_name']] : null;
    }

    /**
     * Projecció pública de la proposta d'una compartició visible.
     *
     * @param array<string, mixed> $share Resultat de find()
     * @return array<string, mixed>
     */
    public function projection(array $share): array
    {
        $p = Db::first(
            'SELECT destination_name, destination_key, country, kind, starts_on, ends_on, lat, lon, transport_mode,
                    total_cents, total_is_estimate, photo_id, composition, compose_status
             FROM proposals WHERE id = ? AND family_id = ?',
            [$share['proposal_id'], $share['family_id']]
        );
        if ($p === null) {
            throw new \RuntimeException('Proposta compartida inexistent');
        }
        $items = Db::all(
            'SELECT id, kind, position, day_number, title, data, price_cents, price_kind, consulted_at, booking_url
             FROM proposal_items WHERE proposal_id = ? AND family_id = ? ORDER BY kind, day_number, position, id',
            [$share['proposal_id'], $share['family_id']]
        );

        $out = self::publicSummary($p + ['owner_name' => $share['owner_name']]);
        $out += ['destination_key' => (string) $p['destination_key'], 'lat' => (float) $p['lat'], 'lon' => (float) $p['lon'],
            'transport_items' => [], 'lodging' => [], 'activities' => [], 'days' => []];

        $activityTitles = [];
        foreach ($items as $it) {
            $d = json_decode((string) $it['data'], true) ?: [];
            $price = $it['price_cents'] !== null ? (int) $it['price_cents'] : null;
            switch ($it['kind']) {
                case 'transport':
                    $mode = (string) ($d['mode'] ?? $p['transport_mode']);
                    // Sense títol, mètode ni durada originals: revelarien el punt de sortida de la família.
                    $out['transport_items'][] = ['mode' => $mode, 'label' => ProposalPresenter::modeLabel($mode),
                        'price_cents' => $price, 'price_kind' => $it['price_kind']];
                    break;
                case 'lodging':
                    $out['lodging'][] = ['title' => self::itemTitle($it, $d), 'kind' => $d['kind'] ?? null, 'rating' => $d['rating'] ?? null,
                        'reviews' => $d['reviews'] ?? null, 'stars' => $d['stars'] ?? null, 'free_cancellation' => $d['free_cancellation'] ?? null,
                        'price_per_night_cents' => $d['price_per_night_cents'] ?? null, 'price_cents' => $price, 'price_kind' => $it['price_kind'],
                        // Sense l'enllaç de reserva: porta les dates (i a vegades els viatgers) de la família.
                        'consulted_at' => $it['consulted_at'], 'included_in_total' => !empty($d['included_in_total'])];
                    break;
                case 'activity':
                    $activityTitles[(int) $it['id']] = (string) $it['title'];
                    $out['activities'][] = ['title' => (string) $it['title'], 'subtype' => $d['subtype'] ?? null, 'is_free' => !empty($d['is_free']),
                        'duration_min' => $d['duration_min'] ?? null, 'url' => $it['booking_url'], 'attribution' => $d['attribution'] ?? null];
                    break;
                case 'day':
                    // Títol del dia en l'idioma actiu si Claude també l'ha redactat en castellà.
                    $dayTitle = (string) (localized($d, 'title') ?: $it['title']);
                    // Pla detallat (0.8.0): les parades del dia són llocs públics d'OSM, sense dades de la família.
                    $stops = [];
                    foreach ((array) ($d['slots'] ?? []) as $slot) {
                        foreach ((array) ($slot['stops'] ?? []) as $stop) {
                            $stops[] = (string) ($stop['place']['name'] ?? '');
                        }
                    }
                    $out['days'][] = ['day_number' => (int) $it['day_number'], 'title' => $dayTitle,
                        'stops' => array_values(array_filter($stops)),
                        'activity_item_ids' => array_map('intval', (array) ($d['activity_item_ids'] ?? []))];
                    break;
            }
        }
        foreach ($out['days'] as &$day) {
            $day['activities'] = $day['stops'] !== [] ? $day['stops']
                : array_values(array_filter(array_map(static fn (int $id): ?string => $activityTitles[$id] ?? null, $day['activity_item_ids'])));
            unset($day['activity_item_ids'], $day['stops']);
        }
        unset($day);
        return $out;
    }

    /**
     * Conversa de comentaris d'una compartició. Cada família destinatària conversa només amb la
     * propietària: la destinatària veu la seva conversa; la propietària, la conversa amb $threadFamily.
     * Els autors de la família activa surten amb el seu nom; els de l'altra, amb el nom visible de la família.
     *
     * @param array<string, mixed> $share find() o findOwned()
     * @param int|null $threadFamily Només per a la propietària: família de la conversa (null = missatges
     *                               antics adreçats a totes les famílies)
     * @return list<array{id: int, body: string, author: string, mine: bool, own_family: bool, created_at: string}>
     */
    public function thread(array $share, ?int $threadFamily = null): array
    {
        $me = $this->familyId();
        if ((int) $share['family_id'] === $me) {
            $filter = $threadFamily === null ? 'c.thread_family_id IS NULL' : 'c.thread_family_id = ?';
            $params = $threadFamily === null ? [] : [$threadFamily];
        } else {
            // Destinatària: la seva conversa i els missatges antics de la propietària per a totes les famílies.
            $filter = '(c.thread_family_id = ? OR (c.thread_family_id IS NULL AND c.family_id = ?))';
            $params = [$me, (int) $share['family_id']];
        }
        $rows = Db::all(
            "SELECT c.id, c.family_id, c.user_id, c.body, c.created_at, u.name AS user_name,
                    COALESCE(NULLIF(f.share_display_name, ''), f.name) AS family_name
             FROM comments c JOIN families f ON f.id = c.family_id LEFT JOIN users u ON u.id = c.user_id
             WHERE c.share_id = ? AND c.proposal_id = ? AND {$filter} ORDER BY c.created_at, c.id",
            array_merge([$share['id'], $share['proposal_id']], $params)
        );
        $userId = \App\Core\Auth::id();
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'body' => (string) $r['body'],
            'own_family' => (int) $r['family_id'] === $me,
            // Només es pot esborrar des de la família amb què es va escriure.
            'mine' => $userId !== null && (int) $r['user_id'] === $userId && (int) $r['family_id'] === $me,
            'author' => (int) $r['family_id'] === $me ? (string) ($r['user_name'] ?? t('Usuari eliminat')) : (string) $r['family_name'],
            'created_at' => (string) $r['created_at'],
        ], $rows);
    }

    /**
     * Converses d'una compartició pròpia, una per família destinatària. En una compartició dirigida
     * n'hi ha sempre una (la propietària hi pot escriure primer); amb totes les famílies, una per
     * cada família que ha comentat (la propietària respon dins de cada una).
     *
     * @param array<string, mixed> $share findOwned()
     * @return list<array{family_id: ?int, family_name: string, comments: list<array<string, mixed>>, can_post: bool}>
     */
    public function ownerThreads(array $share): array
    {
        if ((int) $share['family_id'] !== $this->familyId()) {
            return [];
        }
        $families = [];
        foreach ($this->threadFamilies($share) as $id => $name) {
            $families[] = ['family_id' => $id, 'family_name' => $name, 'can_post' => true];
        }
        if ($share['target_family_id'] === null && Db::first(
            'SELECT 1 FROM comments WHERE share_id = ? AND thread_family_id IS NULL LIMIT 1', [$share['id']]) !== null) {
            $families[] = ['family_id' => null, 'family_name' => t('Totes les famílies (missatges anteriors)'), 'can_post' => false];
        }
        return array_map(fn (array $f): array => $f + ['comments' => $this->thread($share, $f['family_id'])], $families);
    }

    /**
     * Famílies amb qui la propietària pot conversar en una compartició: la destinatària, o les que
     * ja hi han comentat si és per a totes.
     *
     * @param array<string, mixed> $share
     * @return array<int, string> id => nom visible
     */
    private function threadFamilies(array $share): array
    {
        $rows = $share['target_family_id'] !== null
            ? Db::all("SELECT f.id, COALESCE(NULLIF(f.share_display_name, ''), f.name) AS name FROM families f WHERE f.id = ?", [(int) $share['target_family_id']])
            : Db::all(
                "SELECT f.id, COALESCE(NULLIF(f.share_display_name, ''), f.name) AS name
                 FROM families f WHERE f.is_active = 1 AND f.id IN (SELECT c.thread_family_id FROM comments c WHERE c.share_id = ? AND c.family_id = c.thread_family_id)
                 ORDER BY name",
                [$share['id']]
            );
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['id']] = (string) $r['name'];
        }
        return $out;
    }

    /**
     * Família de la conversa on escriu la família activa: la seva, si és destinatària; si és la
     * propietària, $threadFamily (ha de ser una família amb qui pot conversar).
     *
     * @param array<string, mixed> $share
     */
    public function threadFamilyFor(array $share, ?int $threadFamily): int
    {
        if ((int) $share['family_id'] !== $this->familyId()) {
            return $this->familyId();
        }
        $allowed = $this->threadFamilies($share);
        $threadFamily ??= $share['target_family_id'] !== null ? (int) $share['target_family_id'] : null;
        if ($threadFamily === null || !isset($allowed[$threadFamily])) {
            throw new \DomainException(t('Aquesta conversa no existeix.'));
        }
        return $threadFamily;
    }

    /**
     * Afegeix un comentari a la conversa d'una compartició (el comentari és de la família activa).
     * La família destinatària només pot comentar si la compartició ho permet.
     *
     * @param array<string, mixed> $share find() o findOwned()
     * @param int|null $threadFamily Per a la propietària: família de la conversa
     */
    public function comment(array $share, string $body, ?int $userId, ?int $threadFamily = null): int
    {
        $isOwner = (int) $share['family_id'] === $this->familyId();
        if (!$isOwner && !$share['can_comment']) {
            throw new \DomainException(t('Aquesta compartició no admet comentaris.'));
        }
        Db::query(
            'INSERT INTO comments (family_id, proposal_id, share_id, thread_family_id, user_id, body) VALUES (?, ?, ?, ?, ?, ?)',
            [$this->familyId(), $share['proposal_id'], $share['id'], $this->threadFamilyFor($share, $threadFamily), $userId, $body]
        );
        return (int) Db::connection()->lastInsertId();
    }

    /**
     * Avisa per correu els membres de la família destinatària d'una compartició nova de la família activa.
     * Les comparticions amb totes les famílies no s'avisen (seria correu no demanat per a tothom).
     */
    public function notifyNewShare(int $shareId): int
    {
        $row = Db::first(
            "SELECT s.id, s.target_family_id, s.can_clone, p.destination_name, DATEDIFF(p.ends_on, p.starts_on) AS nights, " . self::OWNER_NAME . " AS owner_name
             FROM shares s JOIN proposals p ON p.id = s.proposal_id AND p.family_id = s.family_id JOIN families o ON o.id = s.family_id
             WHERE s.id = ? AND s.family_id = ? AND s.revoked_at IS NULL AND s.target_family_id IS NOT NULL",
            [$shareId, $this->familyId()]
        );
        if ($row === null) {
            return 0;
        }
        $recipients = Db::all(
            'SELECT u.id, u.name, u.email, u.locale FROM family_user fu JOIN users u ON u.id = fu.user_id AND u.is_active = 1
             JOIN families f ON f.id = fu.family_id AND f.is_active = 1 WHERE fu.family_id = ?',
            [(int) $row['target_family_id']]
        );
        $url = \App\Core\Config::get('app.url') . '/compartits/' . (int) $row['id'];
        foreach ($recipients as $u) {
            self::queueMail($u, ':family us ha compartit un viatge', ['family' => (string) $row['owner_name']], 'share-received', [
                'name' => (string) $u['name'], 'ownerName' => (string) $row['owner_name'], 'destination' => (string) $row['destination_name'],
                'nights' => (int) $row['nights'], 'canClone' => (bool) $row['can_clone'], 'url' => $url,
            ]);
        }
        return count($recipients);
    }

    /**
     * Avisa per correu d'un comentari nou de la família activa en un fil. Si comenta la família destinatària,
     * s'avisa qui va crear la compartició (o els administradors de la família propietària); si comenta la
     * propietària, s'avisa qui ha comentat abans des d'altres famílies (o els administradors de la família
     * destinatària). Els destinataris sempre són d'una altra família: només veuen el nom visible de la família.
     *
     * @param array<string, mixed> $share find() o findOwned()
     */
    public function notifyComment(array $share, string $body, ?int $userId, ?int $threadFamily = null): int
    {
        $me = $this->familyId();
        $ownerId = (int) $share['family_id'];
        $meta = Db::first(
            "SELECT s.created_by, s.target_family_id, p.destination_name, COALESCE(NULLIF(f.share_display_name, ''), f.name) AS author_family
             FROM shares s JOIN proposals p ON p.id = s.proposal_id AND p.family_id = s.family_id JOIN families f ON f.id = ?
             WHERE s.id = ? AND s.family_id = ? AND s.revoked_at IS NULL",
            [$me, $share['id'], $ownerId]
        );
        if ($meta === null) {
            return 0;
        }
        $member = 'JOIN family_user fu ON fu.user_id = u.id AND fu.family_id = %s JOIN families fam ON fam.id = fu.family_id AND fam.is_active = 1';
        if ($me !== $ownerId) {
            $recipients = Db::all('SELECT u.id, u.name, u.email, u.locale FROM users u ' . sprintf($member, '?') . ' WHERE u.id = ? AND u.is_active = 1',
                [$ownerId, (int) $meta['created_by']]);
            if ($recipients === []) {
                $recipients = Db::all('SELECT u.id, u.name, u.email, u.locale FROM users u ' . sprintf($member, '?') . " WHERE u.is_active = 1 AND fu.role = 'family_admin'", [$ownerId]);
            }
            $url = \App\Core\Config::get('app.url') . '/propostes/' . (int) $share['proposal_id'] . '#compartir';
        } else {
            // Només la família d'aquesta conversa: qui hi ha comentat o, si encara ningú, els seus administradors.
            $thread = $this->threadFamilyFor($share, $threadFamily);
            $recipients = Db::all(
                'SELECT DISTINCT u.id, u.name, u.email, u.locale FROM comments c JOIN users u ON u.id = c.user_id AND u.is_active = 1 ' . sprintf($member, 'c.family_id') . '
                 WHERE c.share_id = ? AND c.family_id = ? AND c.thread_family_id = ?',
                [$share['id'], $thread, $thread]
            );
            if ($recipients === []) {
                $recipients = Db::all('SELECT u.id, u.name, u.email, u.locale FROM users u ' . sprintf($member, '?') . " WHERE u.is_active = 1 AND fu.role = 'family_admin'",
                    [$thread]);
            }
            $url = \App\Core\Config::get('app.url') . '/compartits/' . (int) $share['id'];
        }
        $excerpt = mb_strlen($body) > 280 ? mb_substr($body, 0, 277) . '...' : $body;
        $sent = 0;
        foreach ($recipients as $u) {
            if ($userId !== null && (int) $u['id'] === $userId) {
                continue;
            }
            self::queueMail($u, 'Comentari nou: :destination', ['destination' => (string) $meta['destination_name']], 'comment-received', [
                'name' => (string) $u['name'], 'authorName' => (string) $meta['author_family'], 'destination' => (string) $meta['destination_name'],
                'excerpt' => $excerpt, 'url' => $url,
            ]);
            $sent++;
        }
        return $sent;
    }

    /**
     * @param array<string, mixed> $user Destinatari (email, locale)
     * @param array<string, scalar> $subjectParams
     * @param array<string, mixed> $data
     */
    private static function queueMail(array $user, string $subject, array $subjectParams, string $template, array $data): void
    {
        \App\Services\Queue\Queue::push('mail.send', ['to' => (string) $user['email'], 'subject' => $subject, 'subject_params' => $subjectParams,
            'template' => $template, 'data' => $data, 'locale' => (string) ($user['locale'] ?? 'ca')], null, 3);
    }

    /** Esborra un comentari propi (de l'usuari) d'un fil al qual la família té accés. */
    public function deleteOwnComment(int $commentId, ?int $userId): bool
    {
        return Db::query('DELETE FROM comments WHERE id = ? AND family_id = ? AND user_id = ?', [$commentId, $this->familyId(), $userId])->rowCount() > 0;
    }

    /**
     * Títol visible d'un element: clau de traducció amb paràmetres si n'hi ha (títols generats pel
     * motor), o el text desat (noms d'establiments, que no es tradueixen).
     *
     * @param array<string, mixed> $item
     * @param array<string, mixed> $data
     */
    private static function itemTitle(array $item, array $data): string
    {
        if (!empty($data['title_key'])) {
            $params = (array) ($data['title_params'] ?? []);
            // El paràmetre «mode» es desa com a clau del mode de transport: es mostra amb el nom en l'idioma actiu.
            if (isset($params['mode'])) {
                $params['mode'] = ProposalPresenter::modeLabel((string) $params['mode']);
            }
            return t((string) $data['title_key'], $params);
        }
        return t((string) $item['title']);
    }

    /** @param array<string, mixed> $row */
    private static function shareFields(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'family_id' => (int) $row['family_id'],
            'proposal_id' => (int) $row['proposal_id'],
            'target_family_id' => $row['target_family_id'] !== null ? (int) $row['target_family_id'] : null,
            'can_clone' => (bool) $row['can_clone'],
            'can_comment' => (bool) $row['can_comment'],
            'owner_name' => (string) ($row['owner_name'] ?? ''),
            'created_at' => (string) $row['created_at'],
        ];
    }

    /**
     * Resum públic: durada en lloc de dates exactes (el calendari de la família és privat).
     *
     * @param array<string, mixed> $r
     * @return array<string, mixed>
     */
    private static function publicSummary(array $r, ?array $photos = null): array
    {
        $nights = (int) (new \DateTimeImmutable((string) $r['starts_on']))->diff(new \DateTimeImmutable((string) $r['ends_on']))->days;
        $mode = (string) $r['transport_mode'];
        return array_filter([
            'share_id' => isset($r['share_id']) ? (int) $r['share_id'] : null,
            'can_clone' => isset($r['can_clone']) ? (bool) $r['can_clone'] : null,
            'can_comment' => isset($r['can_comment']) ? (bool) $r['can_comment'] : null,
            'shared_at' => $r['shared_at'] ?? null,
            'to_all' => array_key_exists('target_family_id', $r) ? $r['target_family_id'] === null : null,
        ], static fn ($v): bool => $v !== null) + [
            'owner_name' => (string) $r['owner_name'],
            'name' => (string) $r['destination_name'],
            'country' => (string) $r['country'],
            'kind' => (string) $r['kind'],
            'nights' => $nights,
            'duration' => tn(':n nit', ':n nits', $nights),
            'transport_mode' => $mode,
            // Sense la durada del trajecte: juntament amb el mode revelaria d'on surt la família.
            'transport' => ProposalPresenter::modeLabel($mode),
            'transport_icon' => ProposalPresenter::MODE_ICONS[$mode] ?? 'route-2',
            'total_cents' => (int) $r['total_cents'],
            'is_estimate' => (bool) $r['total_is_estimate'],
            'photo' => $r['photo_id'] === null ? null
                : ($photos !== null ? ($photos[(int) $r['photo_id']] ?? null) : (new \App\Repositories\DestinationPhotoRepository())->find((int) $r['photo_id'])),
        ];
    }

    /**
     * Esborrat RGPD d'una família (F8): les propostes que altres famílies han clonat d'ella es queden
     * (són seves), però perden l'enllaç amb l'origen. És l'única escriptura sobre dades d'altres famílies
     * i només toca aquestes dues columnes.
     */
    public static function detachFamily(int $familyId): int
    {
        return Db::query('UPDATE proposals SET origin_family_id = NULL, source_proposal_id = NULL WHERE origin_family_id = ?', [$familyId])->rowCount();
    }
}
