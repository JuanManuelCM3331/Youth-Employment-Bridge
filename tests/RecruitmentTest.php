<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use Modules\Applications\Repositories\ApplicationRepository;
use Modules\Applications\Services\ApplicationService;
use Modules\Jobs\Repositories\JobManagementRepository;
use Modules\Jobs\Repositories\JobRepository;
use Modules\Jobs\Services\JobManagementService;
use Modules\Notifications\Repositories\NotificationRepository;
use Modules\Notifications\Controllers\NotificationsController;
use Modules\Notifications\Services\NotificationService;
use Modules\Search\Controllers\SearchController;
use Modules\Search\Repositories\JobInteractionRepository;
use Modules\Search\Services\JobInteractionService;
use Modules\Search\Services\SearchService;
use RuntimeException;

final class RecruitmentTest extends DatabaseTestCase
{
    private const JOB = [
        'title' => 'Diseño', 'description' => 'Diseño digital', 'city' => 'Cali',
        'work_mode' => 'remote', 'experience' => 'Inicial',
        'salary_min' => '1000', 'salary_max' => '1500',
    ];
    private JobManagementService $jobs;
    private ApplicationService $applications;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->sqliteCreateFunction('OCTET_LENGTH', static fn($v) => strlen((string) $v));
        $this->db->exec(<<<'SQL'
            CREATE TABLE companies (id INTEGER PRIMARY KEY, name TEXT, logo_color TEXT);
            CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, cv_path TEXT,
                cv_mime TEXT, cv_original_name TEXT, cv_data BLOB);
            CREATE TABLE jobs (id INTEGER PRIMARY KEY, company_id INTEGER, title TEXT, description TEXT,
                city TEXT, work_mode TEXT, experience TEXT, salary_min INTEGER, salary_max INTEGER,
                status TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
            CREATE TABLE applications (id INTEGER PRIMARY KEY, user_id INTEGER, job_id INTEGER,
                status TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP, UNIQUE(user_id, job_id));
            CREATE TABLE notifications (id INTEGER PRIMARY KEY, user_id INTEGER, message TEXT,
                title TEXT, url TEXT, read_at TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
            INSERT INTO companies VALUES (1, 'A', NULL), (2, 'B', NULL);
            INSERT INTO users (id, name) VALUES (3, 'Titular');
            SQL);
        $this->jobs = new JobManagementService(new JobManagementRepository());
        $this->applications = new ApplicationService(new ApplicationRepository());
    }

    public function testFavoriteActionReturnsTheSavedState(): void
    {
        $this->db->exec('CREATE TABLE saved_jobs (user_id INTEGER, job_id INTEGER)');
        $search = new SearchController(
            new SearchService(new JobRepository()),
            new JobInteractionService(new JobInteractionRepository())
        );
        self::assertTrue($search->toggleSaved(3, 5));
        self::assertSame([5], $search->savedJobIds(3));
        self::assertFalse($search->toggleSaved(3, 5));
        self::assertSame([], $search->savedJobIds(3));
    }

    public function testConfirmationIdentifiesTheAlertWithoutMarkingItRead(): void
    {
        $alerts = new NotificationsController(new NotificationService(new NotificationRepository()));
        $id = $alerts->create(3, 'Postulación enviada.');
        self::assertGreaterThan(0, $id);
        self::assertSame($id, $alerts->forUser(3)[0]['id']);
        self::assertSame(1, $alerts->unreadCount(3));
    }

    public function testOnlyPublishedJobsAppearInSearch(): void
    {
        $search = new JobRepository();
        $id = $this->jobs->create(1, self::JOB);
        $this->jobs->create(2, self::JOB + ['status' => 'draft']);
        self::assertSame([$id], array_column($search->search(), 'id'));
        $this->jobs->update($id, 1, ['title' => 'Título actualizado'] + self::JOB);
        self::assertSame('Título actualizado', $search->search()[0]['title']);
        $this->jobs->close($id, 1);
        self::assertSame([], $search->search());
    }

    public function testIncompleteJobsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->jobs->create(1, ['title' => ''] + self::JOB);
    }

    public function testOnlyOwnerCompanyCanUpdateJob(): void
    {
        $id = $this->jobs->create(1, self::JOB);
        $this->expectException(RuntimeException::class);
        $this->jobs->update($id, 2, self::JOB);
    }

    public function testRelatedCompanySeesOnlyItsOwnApplications(): void
    {
        $id = $this->jobs->create(1, self::JOB);
        $this->applications->apply($id, 3);
        self::assertSame([], $this->applications->byCompany(2));
        $rows = $this->applications->byCompany(1);
        self::assertCount(1, $rows);
        self::assertSame('pending', $rows[0]['status']);
        $this->expectException(RuntimeException::class);
        $this->applications->updateStatus($rows[0]['id'], 2, 'review');
    }

    public function testRejectsDuplicateApplication(): void
    {
        $id = $this->jobs->create(1, self::JOB);
        $this->applications->apply($id, 3);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Ya te postulaste');
        $this->applications->apply($id, 3);
    }

    public function testClosedJobsDoNotAcceptApplications(): void
    {
        $id = $this->jobs->create(1, self::JOB);
        $this->jobs->close($id, 1);
        $this->expectException(InvalidArgumentException::class);
        $this->applications->apply($id, 3);
    }

    public function testNotificationsStayWithTheRecipient(): void
    {
        $repo = new NotificationRepository();
        $id = $repo->create(3, 'Aviso de prueba');
        self::assertSame([], $repo->forUser(4));
        $repo->markAsRead($id, 4);
        self::assertNull($repo->forUser(3)[0]['read_at']);
        $repo->markAsRead($id, 3);
        self::assertNotNull($repo->forUser(3)[0]['read_at']);
    }
}
