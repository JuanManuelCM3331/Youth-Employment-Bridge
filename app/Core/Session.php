<?php

namespace App\Core;

/**
 * Inicio de sesión HTTP con cookies endurecidas.
 *
 * Se configura antes de session_start() para que PHPSESSID viaje con
 * HttpOnly y SameSite=Lax, y con Secure cuando la petición llega por HTTPS.
 */
final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $https = $_SERVER['HTTPS'] ?? '';
        $forwardedProto = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        $isHttps = ($https !== '' && strtolower((string) $https) !== 'off') || $forwardedProto === 'https';

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
    }

    public static function verifyCsrf(array $form, array $server, ?array $json = null): void
    {
        $token = $_SESSION['csrf'] ?? null;
        $candidate = $form['csrf'] ?? $server['HTTP_X_CSRF_TOKEN'] ?? $json['csrf'] ?? null;
        if (!is_string($token) || $token === '' || !is_string($candidate) || !hash_equals($token, $candidate)) {
            throw new \RuntimeException('La sesión del formulario expiró. Recarga la página.');
        }
    }
}
