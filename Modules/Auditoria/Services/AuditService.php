<?php

namespace Modules\Auditoria\Services;

use App\Core\Database;

final class AuditService
{
    // Identificador seudónimo para la ventana de intentos fallidos. No es una contraseña.
    public static function loginKey(string $email): string
    {
        return hash('sha256', strtolower(trim($email)));
    }

    public function log(string $action, string $module, string $description, string $status = 'success', ?int $userId = null, array $payload = []): void
    {
        // Solo metadatos operativos. No registrar consultas, documentos ni texto libre del usuario.
        $metadata = [];
        foreach ($payload as $key => $value) {
            if (str_ends_with((string) $key, '_id') && is_numeric($value)) {
                $metadata[$key] = (int) $value;
            } elseif (in_array($key, ['locked', 'wait_minutes', 'photo_updated', 'size', 'role', 'status', 'type'], true)
                && is_scalar($value)) {
                $metadata[$key] = $value;
            }
        }
        if ($action === 'login_failed' && isset($payload['email'])) {
            $metadata['login_key'] = self::loginKey((string) $payload['email']);
        }

        $statement = Database::connection()->prepare(
            'INSERT INTO audit_logs (user_id, action, module, route, status, description, ip_address, user_agent, payload)
             VALUES (:user_id, :action, :module, :route, :status, :description, :ip_address, :user_agent, :payload)'
        );
        $statement->execute([
            'user_id' => $userId,
            'action' => $action,
            'module' => $module,
            'route' => substr(explode('?', $_SERVER['REQUEST_URI'] ?? 'cli', 2)[0], 0, 255),
            'status' => $status,
            'description' => $description,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
            'user_agent' => substr($_SERVER['HTTP_USER_AGENT'] ?? 'cli', 0, 255),
            'payload' => $metadata ? json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
        ]);
    }
}
