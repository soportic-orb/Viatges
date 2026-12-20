<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Família activa de la petició en curs (la fixa el middleware RequireFamily després
 * de comprovar la pertinença). Els repositoris de família només funcionen amb un context.
 */
final class FamilyContext
{
    private static ?self $current = null;

    public function __construct(
        public readonly int $familyId,
        public readonly string $familyName,
        public readonly int $userId,
        public readonly string $role,
    ) {
    }

    public static function set(?self $context): void
    {
        self::$current = $context;
    }

    public static function current(): ?self
    {
        return self::$current;
    }

    /** @throws \LogicException si no hi ha família activa */
    public static function require(): self
    {
        if (self::$current === null) {
            throw new \LogicException('No hi ha cap família activa: aquesta operació requereix el middleware RequireFamily.');
        }
        return self::$current;
    }

    public function isAdmin(): bool
    {
        return $this->role === 'family_admin';
    }
}
