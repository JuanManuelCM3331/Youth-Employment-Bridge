<?php

declare(strict_types=1);

namespace Tests;

use Modules\Auditoria\Services\AuditService;
use Modules\Identity\Services\DocumentAccess;
use Modules\Identity\Services\MinorDocumentService;
use Modules\Users\Repositories\UserRepository;
use Modules\Users\Services\UserFileService;
use Modules\Users\Services\UserProfileService;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

final class DocumentAccessTest extends DatabaseTestCase
{
    private UserProfileService $profiles;
    private MinorDocumentService $documents;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->exec(<<<'SQL'
            CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT, cv_path TEXT,
                cv_data BLOB, cv_mime TEXT, cv_original_name TEXT);
            CREATE TABLE jobs (id INTEGER PRIMARY KEY, company_id INTEGER);
            CREATE TABLE applications (user_id INTEGER, job_id INTEGER);
            CREATE TABLE user_minor_documents (id INTEGER PRIMARY KEY, user_id INTEGER,
                civil_registry_path TEXT, civil_registry_data BLOB, civil_registry_name TEXT, civil_registry_mime TEXT,
                parent_id_path TEXT, parent_id_data BLOB, parent_id_name TEXT, parent_id_mime TEXT,
                authorization_letter_path TEXT, authorization_letter_data BLOB, authorization_letter_name TEXT, authorization_letter_mime TEXT);
            INSERT INTO users VALUES (1, 'candidate', 'db://cv', 'cv', 'application/pdf', 'personal.pdf');
            INSERT INTO jobs VALUES (3, 7);
            INSERT INTO applications VALUES (1, 3);
            INSERT INTO user_minor_documents VALUES (5, 1,
                null, 'registro', 'privado.pdf', 'application/pdf',
                null, 'acudiente', 'privado.pdf', 'application/pdf',
                null, 'carta', 'privado.pdf', 'application/pdf');
            SQL);
        $this->profiles = new UserProfileService(new UserRepository(), new UserFileService(), new AuditService());
        $this->documents = new MinorDocumentService(__DIR__, $this->db);
    }

    public static function actors(): iterable
    {
        yield 'titular' => [['id' => 1, 'role' => 'candidate'], true, true];
        yield 'administración' => [['id' => 9, 'role' => 'admin'], true, true];
        yield 'empresa relacionada' => [['id' => 2, 'role' => 'recruiter', 'company_id' => 7], true, false];
        yield 'otra empresa' => [['id' => 3, 'role' => 'recruiter', 'company_id' => 8], false, false];
        yield 'otro candidato' => [['id' => 4, 'role' => 'candidate'], false, false];
        yield 'sin sesión' => [null, false, false];
        yield 'suspensión' => [['id' => 1, 'role' => 'candidate', 'status' => 'suspended'], false, false];
        yield 'pendiente de aprobación' => [['id' => 1, 'role' => 'candidate', 'minor_blocked' => 1], false, true];
    }

    #[DataProvider('actors')]
    public function testCvRequiresAValidRelationship(?array $actor, bool $canReadCv, bool $canReadId): void
    {
        if (!$canReadCv) {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionCode(($actor['role'] ?? '') === 'recruiter' ? 404 : 403);
        }
        self::assertSame('cv', $this->profiles->cvForDownload($actor, 1)['data']);
        self::assertSame(1, $this->db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
    }

    #[DataProvider('actors')]
    public function testMinorDocumentsArePrivate(?array $actor, bool $canReadCv, bool $canReadId): void
    {
        if (!$canReadId) {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionCode(403);
        }
        foreach (['civil_registry' => 'registro', 'minor_civil_registry' => 'registro',
                  'parent_id' => 'acudiente', 'minor_parent_id' => 'acudiente',
                  'authorization_letter' => 'carta', 'minor_authorization' => 'carta'] as $type => $expected) {
            $doc = $this->documents->getDocumentForDownload(1, $type, $actor);
            self::assertSame($expected, $doc['data']);
        }
        $logs = $this->db->query('SELECT * FROM audit_logs')->fetchAll();
        self::assertCount(6, $logs);
        self::assertStringNotContainsString('privado.pdf', json_encode($logs, JSON_THROW_ON_ERROR));
    }

    public function testARecruiterCannotReadIdentityScans(): void
    {
        $this->expectExceptionCode(403);
        DocumentAccess::requireOwnerOrAdmin(['id' => 2, 'role' => 'recruiter', 'company_id' => 7], 1);
    }

    public function testCvAccessEndsWithApplication(): void
    {
        $actor = ['id' => 2, 'role' => 'recruiter', 'company_id' => 7];
        self::assertSame('cv', $this->profiles->cvForDownload($actor, 1)['data']);
        $this->db->exec('DELETE FROM applications');
        $this->expectExceptionCode(404);
        $this->profiles->cvForDownload($actor, 1);
    }
}
