<?php

declare(strict_types=1);

namespace App\Core;

/** Política compartida entre el acceso y los botones de la demostración local. */
final class DemoLogin
{
    private const PROFILES = [
        'candidate' => 'ana@yeb.test',
        'minor' => 'menor@yeb.test',
        'company' => 'laura@talentolab.test',
        'admin' => 'admin@yeb.test',
    ];

    public static function isLocal(): bool
    {
        // No inferir el origen únicamente de Host ni de cabeceras reenviadas por proxies.
        $loopback = ['127.0.0.1', '::1', '::ffff:127.0.0.1'];
        if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', $loopback, true)
            || !in_array($_SERVER['SERVER_ADDR'] ?? '', $loopback, true)) {
            return false;
        }

        foreach (['HTTP_FORWARDED', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED_HOST', 'HTTP_X_FORWARDED_PROTO', 'HTTP_X_REAL_IP'] as $header) {
            if (isset($_SERVER[$header])) {
                return false;
            }
        }

        $host = $_SERVER['HTTP_HOST'] ?? '';
        return is_string($host) && preg_match('/^(?:localhost|127\.0\.0\.1|\[::1\])(?::\d{1,5})?$/iD', $host) === 1;
    }

    public static function enabled(): bool
    {
        if (!self::isLocal()) {
            return false;
        }

        Env::load(dirname(__DIR__, 2) . '/.env');
        return Env::bool('YEB_DEMO_LOGIN', true);
    }

    public static function allowsAccount(string $email): bool
    {
        return !in_array(strtolower(trim($email)), self::PROFILES, true) || self::enabled();
    }

    /** @return array<string, string> */
    public static function profiles(): array
    {
        return self::enabled() ? self::PROFILES : [];
    }
}
