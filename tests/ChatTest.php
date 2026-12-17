<?php

declare(strict_types=1);

namespace Tests;

use DomainException;
use InvalidArgumentException;
use Modules\Chat\Repositories\ChatRepository;
use Modules\Chat\Services\ChatService;
use Modules\Notifications\Repositories\NotificationRepository;
use Modules\Notifications\Services\NotificationService;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/** HU-010 / CP-032 a CP-032E. Solo SQLite temporal y notificaciones locales. */
final class ChatTest extends DatabaseTestCase
{
    private const CANDIDATE = ['id' => 1, 'role' => 'candidate', 'name' => 'A'];
    private const RECRUITER = ['id' => 2, 'role' => 'recruiter', 'company_id' => 7];
    private ChatService $chat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->exec(<<<'SQL'
            CREATE TABLE users (
                id INTEGER PRIMARY KEY, name TEXT, email TEXT, role TEXT, company_id INTEGER,
                profile_photo_path TEXT, profile_photo_data BLOB
            );
            CREATE TABLE companies (id INTEGER PRIMARY KEY, name TEXT, city TEXT);
            CREATE TABLE jobs (id INTEGER PRIMARY KEY, title TEXT, company_id INTEGER, city TEXT);
            CREATE TABLE applications (
                id INTEGER PRIMARY KEY, job_id INTEGER, user_id INTEGER, status TEXT, created_at TEXT
            );
            CREATE TABLE messages (
                id INTEGER PRIMARY KEY, application_id INTEGER, sender_id INTEGER, message TEXT,
                read_at TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP
            );
            CREATE TABLE notifications (id INTEGER PRIMARY KEY, user_id INTEGER, message TEXT, title TEXT, url TEXT);
            INSERT INTO users (id, name, role, company_id) VALUES
                (1, 'A', 'candidate', NULL), (2, 'B', 'recruiter', 7), (3, 'C', 'recruiter', 8);
            INSERT INTO companies VALUES (7, 'Empresa de prueba', 'Bogotá');
            INSERT INTO jobs VALUES (4, 'Prácticas', 7, 'Bogotá');
            INSERT INTO applications VALUES (10, 4, 1, 'interview', CURRENT_TIMESTAMP);
            SQL);
        $this->chat = new ChatService(new ChatRepository(), new NotificationService(new NotificationRepository()));
    }

    public static function unavailableAccounts(): iterable
    {
        yield 'otro candidato' => [['id' => 8, 'role' => 'candidate']];
        yield 'otra empresa' => [['id' => 3, 'role' => 'recruiter', 'company_id' => 8]];
        yield 'sin empresa' => [['id' => 2, 'role' => 'recruiter']];
        yield 'sin identidad' => [['role' => 'admin']];
        yield 'suspendido' => [self::CANDIDATE + ['status' => 'suspended']];
        yield 'pendiente de verificación' => [self::CANDIDATE + ['is_minor' => 1, 'minor_blocked' => 1]];
    }

    #[DataProvider('unavailableAccounts')]
    public function testOnlyAuthorizedAccountsMayReadOrWrite(array $actor): void
    {
        $this->chat->sendMessage(10, self::RECRUITER, 'Hola');
        foreach (['read', 'write'] as $operation) {
            try {
                if ($operation === 'read') {
                    $this->chat->getChat(10, $actor);
                } else {
                    $this->chat->sendMessage(10, $actor, 'Mensaje');
                }
                self::fail('La operación requería autorización.');
            } catch (RuntimeException $e) {
                self::assertSame(403, $e->getCode());
            }
        }
        self::assertSame(1, $this->db->query('SELECT COUNT(*) FROM messages')->fetchColumn());
        self::assertSame(1, $this->chat->unreadCount(self::CANDIDATE));
    }

    public function testNotificationAndReadReceiptsAreScopedToTheConversation(): void
    {
        $this->chat->sendMessage(10, self::CANDIDATE, '  Gracias  ');
        self::assertSame(1, $this->chat->unreadCount(self::RECRUITER));
        self::assertSame(0, $this->chat->unreadCount(self::CANDIDATE));
        $result = $this->chat->getChat(10, self::RECRUITER);
        self::assertTrue($result['can_send']);
        self::assertSame('Gracias', $result['messages'][0]['message']);
        self::assertNotNull($result['messages'][0]['read_at']);
        self::assertSame(0, $this->chat->unreadCount(self::RECRUITER));

        $this->chat->sendMessage(10, self::RECRUITER, 'Confirmado');
        self::assertSame(1, $this->chat->unreadCount(self::CANDIDATE));
        self::assertSame([2, 1], $this->db->query('SELECT user_id FROM notifications ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN));
        self::assertCount(2, $this->chat->getChat(10, self::CANDIDATE)['messages']);
    }

    public function testAdminKeepsAuthorizedAccess(): void
    {
        self::assertSame(10, $this->chat->getApplication(10, ['id' => 9, 'role' => 'admin'])['id']);
    }

    public static function closedStates(): iterable
    {
        yield ['accepted'];
        yield ['rejected'];
    }

    #[DataProvider('closedStates')]
    public function testClosedConversationKeepsHistoryButCannotReceiveMessages(string $status): void
    {
        $this->chat->sendMessage(10, self::RECRUITER, 'Historial');
        $this->db->prepare('UPDATE applications SET status = ? WHERE id = 10')->execute([$status]);
        $chat = $this->chat->getChat(10, self::CANDIDATE);
        self::assertFalse($chat['can_send']);
        self::assertCount(1, $chat['messages']);
        $this->expectException(DomainException::class);
        $this->chat->sendMessage(10, self::CANDIDATE, 'Gracias');
    }

    public function testConversationIsUnavailableBeforeInterview(): void
    {
        $this->db->exec("UPDATE applications SET status = 'review'");
        $this->expectException(DomainException::class);
        $this->chat->getChat(10, self::CANDIDATE);
    }

    public function testEmptyMessagesAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->chat->sendMessage(10, self::CANDIDATE, " \t\n ");
    }
}
