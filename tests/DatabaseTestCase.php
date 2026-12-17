<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use PDO;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/** Cada prueba usa su propio esquema efímero. Nunca consulta el .env de MySQL. */
abstract class DatabaseTestCase extends TestCase
{
    protected PDO $db;
    private ?PDO $previous;

    protected function setUp(): void
    {
        parent::setUp();
        $property = new ReflectionProperty(Database::class, 'connection');
        $this->previous = $property->getValue();
        $this->db = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->db->exec('PRAGMA foreign_keys = ON');
        $this->db->sqliteCreateFunction('NOW', static fn(): string => gmdate('Y-m-d H:i:s'));
        $this->db->exec('CREATE TABLE audit_logs (
            id INTEGER PRIMARY KEY, user_id INTEGER, action TEXT, module TEXT,
            route TEXT, status TEXT, description TEXT, ip_address TEXT, user_agent TEXT,
            payload TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP
        )');
        $property->setValue(null, $this->db);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(Database::class, 'connection'))->setValue(null, $this->previous);
        unset($this->db);
        parent::tearDown();
    }
}
