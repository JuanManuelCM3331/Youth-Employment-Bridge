<?php

declare(strict_types=1);

namespace Tests;

use App\Http\Portal;
use App\Http\PortalViewRenderer;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[BackupGlobals(true)]
final class PortalInteractionTest extends TestCase
{
    private function registration(string $action): \DOMXPath
    {
        $_SESSION = ['csrf' => 'form-token'];
        $html = PortalViewRenderer::home([], null, $action, null, null);
        self::assertStringContainsString('id-reader/form.js', $html);
        foreach (['Se completa con el nombre', 'Solo se aceptan imágenes JPG', 'Se completa con la lectura',
            'Se toma del documento', 'Verificación asistida', 'La cédula del reclutador se registra'] as $removed) {
            self::assertStringNotContainsString($removed, $html);
        }
        $dom = new \DOMDocument();
        $dom->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $form = '//form[@id="idScanForm" and @action="?action=' . $action . '"]';
        self::assertSame(1, $xpath->query($form . '//input[@id="idScanImage"]')->length);
        self::assertSame(1, $xpath->query($form . '//button[@id="idScanCamera"]')->length);
        self::assertSame(1, $xpath->query($form . '//input[@name="name" and @required and not(@readonly)]')->length);
        return $xpath;
    }

    public function testRecruiterOnlySubmitsEditableIdentityFields(): void
    {
        $xpath = $this->registration('register_company');
        self::assertSame(1, $xpath->query('//form[@data-scan-mode="recruiter"]//input[@name="cedula" and @required and not(@readonly)]')->length);
        self::assertSame(0, $xpath->query('//input[@name="id_scan" or @name="birth_date" or (@type="file" and @name)]')->length);
    }

    public function testCandidateStillUsesDocumentAndBirthDate(): void
    {
        $xpath = $this->registration('register');
        self::assertSame(2, $xpath->query('//input[(@name="cedula" or @name="birth_date") and @readonly]')->length);
        self::assertSame(2, $xpath->query('//input[@name="id_scan" or @name="id_scan_image"]')->length);
    }

    public function testOnlyInlinePostsUseActionFeedback(): void
    {
        $check = new ReflectionMethod(Portal::class, 'wantsActionFeedback');
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_GET['action'] = 'apply';
        unset($_SERVER['HTTP_X_YEB_ACTION']);
        self::assertFalse($check->invoke(null));
        $_SERVER['HTTP_X_YEB_ACTION'] = 'inline';
        foreach (['apply', 'close_job', 'send_message', 'admin_suspend_user', 'upload_cv'] as $action) {
            $_GET['action'] = $action;
            self::assertTrue($check->invoke(null));
        }
        foreach (['login', 'logout', 'register', 'register_company'] as $action) {
            $_GET['action'] = $action;
            self::assertFalse($check->invoke(null));
        }
        $_GET['action'] = 'apply';
        $_SERVER['REQUEST_METHOD'] = 'GET';
        self::assertFalse($check->invoke(null));
    }
}
