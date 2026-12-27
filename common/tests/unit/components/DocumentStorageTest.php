<?php

namespace common\tests\unit\components;

use Codeception\Test\Unit;
use common\components\DocumentStorage;
use common\components\SafeDownload;
use InvalidArgumentException;
use Yii;
use yii\helpers\FileHelper;
use yii\web\Application;
use yii\web\NotFoundHttpException;
use yii\web\UploadedFile;

/** Filesystem tests use isolated temporary aliases, never the user's attachment directories. */
class DocumentStorageTest extends Unit
{
    private $directory;
    private $originalAliases;
    private $originalApplication;

    protected function _before()
    {
        // Load application classes before replacing their namespace aliases with test storage paths.
        class_exists(DocumentStorage::class);
        class_exists(SafeDownload::class);
        $this->originalAliases = Yii::$aliases;
        $this->originalApplication = Yii::$app;
        $this->directory = sys_get_temp_dir() . '/ildis-storage-test-' . bin2hex(random_bytes(10));
        FileHelper::createDirectory($this->directory);
        new Application([
            'id' => 'document-storage-tests',
            'basePath' => $this->directory,
            'components' => [
                'request' => [
                    'cookieValidationKey' => 'isolated-test-key',
                    'scriptFile' => __FILE__,
                    'scriptUrl' => '/index.php',
                ],
            ],
        ]);
        Yii::setAlias('@common', $this->directory . '/common');
        Yii::setAlias('@frontend', $this->directory . '/frontend');
        Yii::setAlias('@backend', $this->directory . '/backend');
        foreach (['@common/dokumen', '@frontend/web/uploads/dokumen', '@backend/web/uploads'] as $alias) {
            FileHelper::createDirectory(Yii::getAlias($alias));
        }
    }

    protected function _after()
    {
        $stream = Yii::$app->response->stream;
        if (is_array($stream) && is_resource($stream[0])) {
            fclose($stream[0]);
        }
        Yii::$app = $this->originalApplication;
        Yii::$aliases = $this->originalAliases;
        // Only the randomized test directory created above may be removed recursively.
        $temporaryRoot = realpath(sys_get_temp_dir());
        $resolved = realpath($this->directory);
        if ($resolved !== false
            && dirname($resolved) === $temporaryRoot
            && strpos(basename($resolved), 'ildis-storage-test-') === 0) {
            FileHelper::removeDirectory($resolved);
        }
    }

    public function testUniqueNamesAndIndependentFiles(): void
    {
        $first = DocumentStorage::store($this->upload('same.pdf', $this->pdf('first')));
        $second = DocumentStorage::store($this->upload('same.pdf', $this->pdf('second')));
        $this->assertNotSame($first, $second);
        $this->assertMatchesRegularExpression('/^pdf-[a-f0-9]{40}\.pdf$/', $first);
        $this->assertSame($this->pdf('first'), file_get_contents(DocumentStorage::resolve($first)));
        $this->assertSame($this->pdf('second'), file_get_contents(DocumentStorage::resolve($second)));
    }

    public function testRollbackDeletesOnlyNewFileAndKeepsExistingAttachment(): void
    {
        $legacy = Yii::getAlias('@common/dokumen/existing.pdf');
        file_put_contents($legacy, $this->pdf('existing'));
        $new = DocumentStorage::store($this->upload('replacement.pdf', $this->pdf('replacement')));
        DocumentStorage::deleteNew('existing.pdf');
        DocumentStorage::deleteNew($new);
        $this->assertFileExists($legacy);
        $this->assertFalse(DocumentStorage::exists($new));
    }

    public function testLegacyBasesAndKnownRelativeReferencesResolve(): void
    {
        foreach (['@common/dokumen', '@frontend/web/uploads/dokumen', '@backend/web/uploads'] as $index => $alias) {
            $name = 'legacy-' . $index . '.pdf';
            file_put_contents(Yii::getAlias($alias . '/' . $name), $this->pdf('legacy'));
            $this->assertSame(realpath(Yii::getAlias($alias . '/' . $name)), DocumentStorage::resolve($name));
        }
        $this->assertTrue(DocumentStorage::exists('uploads/dokumen/legacy-1.pdf'));
        $this->assertTrue(DocumentStorage::exists('/common/dokumen/legacy-0.pdf'));
        $this->assertNull(DocumentStorage::resolve('missing.pdf'));
    }

    public function testTraversalAndRemoteReferencesAreRejected(): void
    {
        file_put_contents(Yii::getAlias('@common/dokumen/example.pdf'), $this->pdf('existing'));
        foreach ([
            '../example.pdf', '..\\example.pdf', '/example.pdf',
            'uploads/dokumen/../example.pdf', '%2e%2e%2fexample.pdf',
            'https://example.test/example.pdf', "example.pdf\0", '.hidden.pdf',
        ] as $reference) {
            $this->assertNull(DocumentStorage::resolve($reference), $reference);
        }
    }

    public function testSymlinkCannotEscapeStorage(): void
    {
        $outside = $this->directory . '/outside.pdf';
        file_put_contents($outside, $this->pdf('outside'));
        $link = Yii::getAlias('@common/dokumen/link.pdf');
        if (!@symlink($outside, $link)) {
            $this->markTestSkipped('The host does not permit creating a symlink.');
        }
        $this->assertNull(DocumentStorage::resolve('link.pdf'));
    }

    public function testBrowserMimeCannotDisguiseTextAsPdf(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DocumentStorage::store($this->upload('fake.pdf', str_repeat('plain text', 10)));
    }

    public function testRealPdfWithWrongExtensionIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DocumentStorage::store($this->upload('document.php', $this->pdf('valid')));
    }

    public function testDangerousOriginalFilenameIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DocumentStorage::store($this->upload('../document.pdf', $this->pdf('valid')));
    }

    public function testTruncatedPdfIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DocumentStorage::store($this->upload('truncated.pdf', str_replace('%%EOF', '', $this->pdf('truncated'))));
    }

    public function testUploadErrorIsRejected(): void
    {
        $file = $this->upload('partial.pdf', $this->pdf('partial'));
        $file->error = UPLOAD_ERR_PARTIAL;
        $this->expectException(InvalidArgumentException::class);
        DocumentStorage::store($file);
    }

    public function testMissingTemporaryFileIsRejected(): void
    {
        $file = $this->upload('missing.pdf', $this->pdf('valid'));
        unlink($file->tempName);
        $this->expectException(InvalidArgumentException::class);
        DocumentStorage::store($file);
    }

    public function testActualSizeLimitCannotBeBypassedWithBrowserSize(): void
    {
        $file = $this->upload('oversized.pdf', $this->pdf('oversized'));
        $handle = fopen($file->tempName, 'ab');
        ftruncate($handle, DocumentStorage::MAX_PDF_SIZE + 1);
        fclose($handle);
        clearstatcache(true, $file->tempName);
        $file->size = 1;
        $this->expectException(InvalidArgumentException::class);
        DocumentStorage::store($file);
    }

    public function testPreviewResponseHeadersAndBytes(): void
    {
        $content = $this->pdf('preview');
        $filename = DocumentStorage::store($this->upload('preview.pdf', $content));
        $response = SafeDownload::sendDocument($filename, true);
        $this->assertSame(200, $response->statusCode);
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('private, no-store', $response->headers->get('Cache-Control'));
        $this->assertStringStartsWith('inline;', $response->headers->get('Content-Disposition'));
        $this->assertSame(strlen($content), (int) $response->headers->get('Content-Length'));
        rewind($response->stream[0]);
        $this->assertSame($content, stream_get_contents($response->stream[0]));
    }

    public function testDownloadResponseUsesAttachmentDisposition(): void
    {
        $filename = DocumentStorage::store($this->upload('download.pdf', $this->pdf('download')));
        $response = SafeDownload::sendDocument($filename);
        $this->assertStringStartsWith('attachment;', $response->headers->get('Content-Disposition'));
    }

    public function testSafeDownloadRejectsUnapprovedDirectory(): void
    {
        $this->expectException(NotFoundHttpException::class);
        SafeDownload::sendFile('@common/config', 'main.php');
    }

    private function upload(string $name, string $content): UploadedFile
    {
        $path = tempnam($this->directory, 'upload-');
        file_put_contents($path, $content);
        return new UploadedFile([
            'name' => $name,
            'tempName' => $path,
            'type' => 'application/pdf',
            'size' => strlen($content),
            'error' => UPLOAD_ERR_OK,
        ]);
    }

    private function pdf(string $marker): string
    {
        return "%PDF-1.4\n% fixture " . $marker . "\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
    }
}
