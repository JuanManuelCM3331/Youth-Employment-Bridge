<?php

declare(strict_types=1);

namespace Tests;

use App\Core\DemoLogin;
use App\Http\PortalViewRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DemoLoginTest extends TestCase
{
    private const LOCAL = [
        'REMOTE_ADDR' => '127.0.0.1',
        'SERVER_ADDR' => '127.0.0.1',
        'HTTP_HOST' => 'localhost',
    ];

    private array $server;
    private ?array $session;
    private string|false $demoFlag;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
        $this->session = $_SESSION ?? null;
        $this->demoFlag = getenv('YEB_DEMO_LOGIN');
        putenv('YEB_DEMO_LOGIN=1');
        $_SERVER = self::LOCAL;
        $_SESSION = ['csrf' => 'synthetic-csrf'];
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        if ($this->session === null) {
            unset($_SESSION);
        } else {
            $_SESSION = $this->session;
        }
        putenv($this->demoFlag === false ? 'YEB_DEMO_LOGIN' : 'YEB_DEMO_LOGIN=' . $this->demoFlag);
    }

    public function testLocalLoginPreservesAllFourProfilesAndTheNormalForm(): void
    {
        $view = $this->renderLogin();
        self::assertTrue(DemoLogin::isLocal());
        self::assertTrue(DemoLogin::enabled());
        self::assertCount(4, DemoLogin::profiles());
        self::assertSame(4, substr_count($view, 'onclick="fillLogin('));
        self::assertTrue(str_contains($view, 'function fillLogin('));
        foreach (DemoLogin::profiles() as $email) {
            self::assertTrue(DemoLogin::allowsAccount($email));
            self::assertTrue(str_contains($view, 'data-email="' . $email . '"'));
        }
    }

    public function testDirectIpv6LoopbackSupportsAnExplicitPort(): void
    {
        $_SERVER = ['REMOTE_ADDR' => '::1', 'SERVER_ADDR' => '::1', 'HTTP_HOST' => '[::1]:8080'];
        self::assertTrue(DemoLogin::enabled());
    }

    public function testLocalFlagCanDisableDemosWithoutDisablingLocalDetection(): void
    {
        $profiles = DemoLogin::profiles();
        putenv('YEB_DEMO_LOGIN=0');
        self::assertTrue(DemoLogin::isLocal());
        $this->assertNormalLoginOnly($profiles);
    }

    public static function outsideLocalDevelopment(): iterable
    {
        yield 'servidor público' => [['HTTP_HOST' => 'yeb.example.org']];
        yield 'conexión externa' => [['REMOTE_ADDR' => '192.0.2.1']];
        yield 'servidor fuera del equipo' => [['SERVER_ADDR' => '192.0.2.2']];
        yield 'proxy inverso' => [['HTTP_X_FORWARDED_PROTO' => 'https']];
        yield 'proxy estándar' => [['HTTP_FORWARDED' => 'for=192.0.2.3']];
        yield 'sin datos de red' => [['REMOTE_ADDR' => null, 'SERVER_ADDR' => null]];
    }

    #[DataProvider('outsideLocalDevelopment')]
    public function testNonlocalRequestsCannotUseDemoProfilesEvenWithFlagEnabled(array $overrides): void
    {
        $profiles = DemoLogin::profiles();
        $_SERVER = $overrides + self::LOCAL;
        self::assertFalse(DemoLogin::isLocal());
        $this->assertNormalLoginOnly($profiles);
    }

    private function assertNormalLoginOnly(array $profiles): void
    {
        $view = $this->renderLogin();
        self::assertFalse(DemoLogin::enabled());
        self::assertSame([], DemoLogin::profiles());
        self::assertFalse(str_contains($view, 'demo-accounts'));
        self::assertFalse(str_contains($view, 'fillLogin'));
        self::assertFalse(str_contains($view, 'Cuentas de demostración'));
        self::assertTrue(DemoLogin::allowsAccount('person@example.org'));
        self::assertCount(4, $profiles);
        foreach ($profiles as $email) {
            self::assertFalse(str_contains($view, $email));
            self::assertFalse(DemoLogin::allowsAccount(' ' . strtoupper($email) . ' '));
        }
    }

    private function renderLogin(): string
    {
        $view = PortalViewRenderer::home([], null, 'login', null, null);
        foreach (['id="loginForm"', 'id="loginEmail"', 'id="loginPassword"', 'name="csrf" value="synthetic-csrf"', 'type="submit"'] as $field) {
            self::assertTrue(str_contains($view, $field), $field);
        }
        return $view;
    }
}
