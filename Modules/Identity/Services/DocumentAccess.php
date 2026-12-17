<?php

declare(strict_types=1);

namespace Modules\Identity\Services;

use RuntimeException;

/** La relación laboral permite consultar el CV, nunca los soportes de identidad. */
final class DocumentAccess
{
    public static function requireOwnerOrAdmin(?array $actor, int $ownerId): void
    {
        $actorId = (int) ($actor['id'] ?? 0);
        $role = $actor['role'] ?? '';
        if ($actorId < 1 || $ownerId < 1 || ($actor['status'] ?? 'active') !== 'active'
            || ($role !== 'admin' && !($role === 'candidate' && $actorId === $ownerId))) {
            throw new RuntimeException('No tienes permisos para consultar ese documento.', 403);
        }
    }
}
