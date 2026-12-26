<?php
/**
 * Regression tests for FileHelper::sanitizeFilename().
 *
 * The previous implementation only rewrote the file extension and returned the
 * client-supplied name otherwise. That let an authenticated upload carry '/',
 * '\', '..', or NUL into the destination path and write OUTSIDE the intended
 * directory (path traversal / arbitrary write).
 *
 * This test is pure logic (no database).
 */

declare(strict_types=1);

namespace tests\unit;

use backend\web\components\FileHelper;
use Codeception\Test\Unit;

final class FileHelperSanitizeTest extends Unit
{
    private const ALLOWED = ['jpg', 'jpeg', 'png', 'pdf'];

    public function testTraversalAttemptsAreNeutralised(): void
    {
        $cases = [
            'normal traversal (forward slash)' => '../../etc/passwd',
            'traversal (backslash)' => '..\\..\\windows\\win.ini',
            'traversal (mixed separator)' => 'sub/..\\..\\secret.pdf',
            'encoded parent token' => '....//....//config.pdf',
            'absolute unix path' => '/var/www/html/index.php',
            'absolute windows path' => 'C:\\inetpub\\wwwroot\\shell.aspx',
            'bare parent token' => '..',
            'single dot' => '.',
        ];

        foreach ($cases as $label => $input) {
            $out = FileHelper::sanitizeFilename($input, self::ALLOWED);
            $this->assertTrue($this->isSafeLeaf($out), "traversal neutralised: $label -> $out");
        }
    }

    public function testControlBytesAreStripped(): void
    {
        $cases = [
            'NUL truncation' => "evil.php\0.pdf",
            'newline injection' => "evil.pdf\n.txt",
            'CR injection' => "evil.pdf\r.txt",
        ];

        foreach ($cases as $label => $input) {
            $out = FileHelper::sanitizeFilename($input, self::ALLOWED);
            $this->assertTrue($this->isSafeLeaf($out), "control bytes stripped: $label -> $out");
        }
    }

    public function testDangerousExtensionsAreRewrittenToTxt(): void
    {
        $out = FileHelper::sanitizeFilename('payload.php', self::ALLOWED);
        $this->assertSame('payload.txt', $out, "dangerous extension rewritten: payload.php -> $out");
        $this->assertStringEndsWith('.txt', $out, 'rewritten name keeps the .txt suffix');

        $out2 = FileHelper::sanitizeFilename('report.PDF', self::ALLOWED);
        $this->assertContains($out2, ['report.PDF', 'report.pdf'], 'allowed PDF (upper) is not rejected: -> ' . $out2);

        $out3 = FileHelper::sanitizeFilename('notes.txt', self::ALLOWED);
        $this->assertStringEndsWith('.txt', $out3, 'txt extension (not in default allowlist) stays txt: -> ' . $out3);
    }

    public function testBenignNamesPassThroughIntact(): void
    {
        $out = FileHelper::sanitizeFilename('SK-Rektor-741-2025.pdf', self::ALLOWED);
        $this->assertSame('SK-Rektor-741-2025.pdf', $out, "benign pdf name preserved: -> $out");

        $out = FileHelper::sanitizeFilename('Foto Wisuda (final).jpg', self::ALLOWED);
        $this->assertTrue(
            $this->isSafeLeaf($out) && str_ends_with(strtolower($out), '.jpg'),
            "benign jpg name with spaces preserved (safe leaf): -> $out"
        );
    }

    public function testUnusableInputYieldsSafeLeaf(): void
    {
        foreach (['empty string', '   ', "\0", '...'] as $input) {
            $out = FileHelper::sanitizeFilename($input, self::ALLOWED);
            $this->assertTrue(
                $this->isSafeLeaf($out),
                'unusable input yields a safe leaf: ' . json_encode($input) . ' -> ' . $out
            );
        }
    }

    public function testCustomAllowlistIsHonoured(): void
    {
        $out = FileHelper::sanitizeFilename('scan.tiff', ['tiff']);
        $this->assertSame('scan.tiff', $out, "custom allowlist admits tiff: -> $out");

        $out2 = FileHelper::sanitizeFilename('scan.jpg', ['tiff']);
        $this->assertStringEndsWith('.txt', $out2, "custom allowlist rejects jpg -> txt: -> $out2");
    }

    /** A safe result is a non-empty leaf: no separators, no traversal, no control bytes. */
    private function isSafeLeaf(string $name): bool
    {
        if ($name === '') {
            return false;
        }
        if (str_contains($name, '/') || str_contains($name, '\\')) {
            return false;
        }
        if (str_contains($name, '..')) {
            return false;
        }
        if ($name === '.' || $name === '..') {
            return false;
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $name)) {
            return false;
        }
        return true;
    }
}
