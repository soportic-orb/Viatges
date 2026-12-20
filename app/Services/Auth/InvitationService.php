<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Core\Config;
use App\Core\Db;
use App\Core\Mailer;
use App\Repositories\FamilyRepository;
use App\Repositories\InvitationRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLog;

/**
 * Alta d'usuaris per invitació. El sistema mai genera ni mostra contrasenyes:
 * la persona convidada la tria en acceptar.
 *
 * Si el correu ja és d'un usuari existent, se l'afegeix directament a la família
 * i se li envia un avís (no cal invitació).
 */
final class InvitationService
{
    public function __construct(
        private readonly UserRepository $users = new UserRepository(),
        private readonly FamilyRepository $families = new FamilyRepository(),
        private readonly InvitationRepository $invitations = new InvitationRepository(),
    ) {
    }

    /**
     * @param bool $directAdd Si el correu ja té compte, l'afegeix directament (només el superadmin).
     *                        Si és fals, la persona ha d'acceptar la invitació amb la seva contrasenya.
     * @return array{type: 'invited'|'added'|'already_member', id: int}
     */
    public function invite(string $email, ?int $familyId, ?string $role, bool $superadmin, ?int $invitedBy, bool $directAdd = true): array
    {
        $email = mb_strtolower(trim($email));
        if ($familyId === null && !$superadmin) {
            throw new \InvalidArgumentException(t('Cal una família o el rol de superadmin.'));
        }
        $family = $familyId !== null ? $this->families->find($familyId) : null;
        if ($familyId !== null && $family === null) {
            throw new \InvalidArgumentException(t('La família no existeix.'));
        }
        $role = $familyId !== null ? ($role === 'family_admin' ? 'family_admin' : 'member') : null;

        $existing = $this->users->findByEmail($email);
        if ($existing !== null && $familyId !== null && !$superadmin && $this->families->roleOf((int) $existing['id'], $familyId) !== null) {
            return ['type' => 'already_member', 'id' => (int) $existing['id']];
        }
        if ($existing !== null && $directAdd) {
            $userId = (int) $existing['id'];
            if ($familyId !== null) {
                $this->families->addMember($familyId, $userId, (string) $role);
                AuditLog::record('membership.added', 'user', $userId, ['role' => $role], $familyId);
            }
            if ($superadmin && (int) $existing['is_superadmin'] !== 1) {
                $this->users->update($userId, (string) $existing['name'], (bool) $existing['is_active'], true);
                AuditLog::record('user.superadmin_granted', 'user', $userId);
            }
            Mailer::send($email, 'T\'han afegit a Viatges', 'added', [
                'name' => $existing['name'],
                'familyName' => $family['name'] ?? null,
                'superadmin' => $superadmin,
                'url' => Config::get('app.url') . '/entrar',
            ], (string) ($existing['locale'] ?? 'ca'));
            return ['type' => 'added', 'id' => $userId];
        }

        $token = Token::generate();
        $id = Db::transaction(function () use ($email, $familyId, $role, $superadmin, $token, $invitedBy): int {
            $this->invitations->revokePendingFor($email, $familyId);
            return $this->invitations->create($email, $familyId, $role, $superadmin, Token::hash($token), $invitedBy);
        });
        AuditLog::record('invitation.created', 'invitation', $id, ['email' => $email, 'role' => $role, 'superadmin' => $superadmin], $familyId);
        $this->sendInvitation($email, $token, $family['name'] ?? null, $superadmin);
        return ['type' => 'invited', 'id' => $id];
    }

    /** Torna a enviar una invitació pendent amb un token nou (l'anterior deixa de funcionar). */
    public function resend(int $invitationId, ?int $invitedBy): void
    {
        $inv = $this->invitations->find($invitationId);
        if ($inv === null || $inv['accepted_at'] !== null) {
            throw new \InvalidArgumentException(t('Aquesta invitació ja no es pot tornar a enviar.'));
        }
        $this->invite((string) $inv['email'], $inv['family_id'] !== null ? (int) $inv['family_id'] : null, $inv['role'], (bool) $inv['is_superadmin'], $invitedBy);
    }

    public function revoke(int $invitationId): void
    {
        $this->invitations->revoke($invitationId);
        AuditLog::record('invitation.revoked', 'invitation', $invitationId);
    }

    /** @return array<string, mixed>|null Invitació vàlida per al token. */
    public function findValid(string $token): ?array
    {
        return $this->invitations->findValidByHash(Token::hash($token));
    }

    /**
     * Accepta la invitació: crea l'usuari amb la contrasenya triada i el vincula a la família.
     *
     * @return array<string, mixed> Usuari creat
     */
    public function accept(string $token, string $name, string $password): array
    {
        return Db::transaction(function () use ($token, $name, $password): array {
            $inv = Db::first(
                'SELECT * FROM invitations WHERE token_hash = ? AND accepted_at IS NULL AND revoked_at IS NULL
                 AND expires_at > UTC_TIMESTAMP() FOR UPDATE',
                [Token::hash($token)]
            );
            if ($inv === null) {
                throw new \RuntimeException(t('La invitació no és vàlida o ha caducat.'));
            }
            if ($this->users->findByEmail((string) $inv['email']) !== null) {
                throw new \RuntimeException(t('Ja hi ha un compte amb aquest correu. Inicia sessió.'));
            }
            $userId = $this->users->create((string) $inv['email'], $name, $password, (bool) $inv['is_superadmin']);
            if ($inv['family_id'] !== null) {
                $this->families->addMember((int) $inv['family_id'], $userId, (string) ($inv['role'] ?? 'member'));
            }
            $this->invitations->markAccepted((int) $inv['id']);
            AuditLog::record('invitation.accepted', 'user', $userId, ['invitation' => (int) $inv['id']], $inv['family_id'] !== null ? (int) $inv['family_id'] : null);
            return (array) $this->users->find($userId);
        });
    }

    /**
     * Accepta una invitació adreçada a un compte que ja existeix (la persona ja s'ha identificat
     * amb la seva contrasenya). Només afegeix la pertinença a la família.
     *
     * @return array<string, mixed> Usuari
     */
    public function acceptExisting(string $token, int $userId): array
    {
        return Db::transaction(function () use ($token, $userId): array {
            $inv = Db::first(
                'SELECT * FROM invitations WHERE token_hash = ? AND accepted_at IS NULL AND revoked_at IS NULL
                 AND expires_at > UTC_TIMESTAMP() FOR UPDATE',
                [Token::hash($token)]
            );
            $user = $this->users->find($userId);
            if ($inv === null || $user === null || mb_strtolower((string) $user['email']) !== mb_strtolower((string) $inv['email'])) {
                throw new \RuntimeException(t('La invitació no és vàlida o ha caducat.'));
            }
            if ($inv['family_id'] !== null) {
                $this->families->addMember((int) $inv['family_id'], $userId, (string) ($inv['role'] ?? 'member'));
            }
            if ((int) $inv['is_superadmin'] === 1 && (int) $user['is_superadmin'] !== 1) {
                $this->users->update($userId, (string) $user['name'], (bool) $user['is_active'], true);
            }
            $this->invitations->markAccepted((int) $inv['id']);
            AuditLog::record('invitation.accepted', 'user', $userId, ['invitation' => (int) $inv['id'], 'existing' => true], $inv['family_id'] !== null ? (int) $inv['family_id'] : null);
            return (array) $this->users->find($userId);
        });
    }

    private function sendInvitation(string $email, string $token, ?string $familyName, bool $superadmin): void
    {
        Mailer::send($email, 'Invitació a Viatges', 'invitation', [
            'familyName' => $familyName,
            'superadmin' => $superadmin,
            'url' => Config::get('app.url') . '/invitacio/' . $token,
            'hours' => InvitationRepository::TTL_HOURS,
        ]);
    }
}
