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

    /**
     * Executa codi amb una família activa fora d'una petició web (feines del worker).
     * El rol 'system' no és d'administració; el context anterior es restaura sempre.
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public static function runAs(int $familyId, callable $fn): mixed
    {
        $previous = self::$current;
        self::$current = new self($familyId, '', 0, 'system');
        try {
            return $fn();
        } finally {
            self::$current = $previous;
        }
    }

    public function isAdmin(): bool
    {
        return $this->role === 'family_admin';
    }
}
