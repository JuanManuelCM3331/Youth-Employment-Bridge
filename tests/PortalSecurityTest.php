<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Session;
use App\Http\PortalViewRenderer;
use Modules\Auditoria\Services\AuditService;
use Modules\Dashboard\Repositories\DashboardRepository;
use Modules\Dashboard\Services\DashboardService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use RuntimeException;

final class PortalSecurityTest extends DatabaseTestCase
{
    private array $server;
    private ?array $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->server = $_SERVER;
        $this->session = $_SESSION ?? null;
        $_SESSION = ['csrf' => bin2hex(random_bytes(32))];
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        if ($this->session === null) {
            unset($_SESSION);
        } else {
            $_SESSION = $this->session;
        }
        parent::tearDown();
    }

    #[RunInSeparateProcess]
    public function testHttpsSessionCookie(): void
    {
        $_SERVER['HTTPS'] = 'on';
        ini_set('session.save_path', sys_get_temp_dir());
        Session::start();
        $flags = session_get_cookie_params();
        session_destroy();
        self::assertTrue($flags['secure']);
        self::assertTrue($flags['httponly']);
        self::assertSame('Lax', $flags['samesite']);
        self::assertSame('1', ini_get('session.use_strict_mode'));
        self::assertSame('1', ini_get('session.use_only_cookies'));
    }

    public function testCsrfSupportsFormsPushHeaderAndPushBody(): void
    {
        $token = $_SESSION['csrf'];
        Session::verifyCsrf(['csrf' => $token], []);
        Session::verifyCsrf([], ['HTTP_X_CSRF_TOKEN' => $token]);
        Session::verifyCsrf([], [], ['csrf' => $token]);
        self::assertSame($token, $_SESSION['csrf']);
    }

    public static function invalidTokens(): iterable
    {
        yield 'omitido' => [[]];
        yield 'vacío' => [['csrf' => '']];
        yield 'no textual' => [['csrf' => []]];
        yield 'otra sesión' => [['csrf' => 'invalid']];
    }

    #[DataProvider('invalidTokens')]
    public function testFormRequiresSessionToken(array $form): void
    {
        $this->expectException(RuntimeException::class);
        Session::verifyCsrf($form, []);
    }

    public function testPublicFormsStillContainSessionToken(): void
    {
        foreach (['login', 'register', 'register_company'] as $action) {
            $html = PortalViewRenderer::home([], null, $action, null, null);
            self::assertStringContainsString('name="csrf" value="' . $_SESSION['csrf'] . '"', $html);
        }
    }

    public function testAuditRetainsTheFailedLoginCounterKeyButOmitsPersonalData(): void
    {
        $_SERVER['REQUEST_URI'] = '/index.php?search=privado';
        $audit = new AuditService();
        $audit->log('login_failed', 'Auth', 'Rechazado', 'failed', null, [
            'email' => ' Persona@Example.org ', 'locked' => true,
            'cedula' => 'privado', 'file' => ['name' => 'privado'],
        ]);
        $row = $this->db->query('SELECT * FROM audit_logs')->fetch();
        self::assertSame('/index.php', $row['route']);
        self::assertSame([
            'locked' => true,
            'login_key' => AuditService::loginKey('persona@example.org'),
        ], json_decode($row['payload'], true, flags: JSON_THROW_ON_ERROR));
        self::assertNotSame(AuditService::loginKey('otra@example.org'), AuditService::loginKey('persona@example.org'));
    }

    public function testAdminCannotDeleteOwnAccount(): void
    {
        $admin = new DashboardService(new DashboardRepository(), new AuditService());
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('propia cuenta');
        $admin->deleteUser(10, 10);
    }

    public function testPublicSchemaNeverSeedsAccounts(): void
    {
        $sql = file_get_contents(dirname(__DIR__) . '/database/infinityfree_full.sql');
        self::assertStringContainsString('CREATE TABLE IF NOT EXISTS users', $sql);
        self::assertDoesNotMatchRegularExpression('/^\s*(INSERT|REPLACE|UPDATE|DELETE)\s+/mi', $sql);
    }
}
