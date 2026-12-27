<?php

namespace backend\tests\unit\controllers;

use backend\controllers\PeraturanController;
use backend\models\DataLampiran;
use backend\models\Peraturan;
use Codeception\Test\Unit;
use Yii;
use yii\base\Component;
use yii\db\Connection;
use yii\helpers\FileHelper;
use yii\web\Application;
use yii\web\IdentityInterface;
use yii\web\NotFoundHttpException;
use yii\web\UploadedFile;

/** Exercises the real actions against disposable SQLite data and temporary storage. */
class PeraturanWorkflowTest extends Unit
{
    private $previousApp;
    private $directory;
    private $commonAlias;
    private $controller;

    protected function _before()
    {
        $this->previousApp = Yii::$app;
        $this->commonAlias = Yii::getAlias('@common/dokumen');
        $this->directory = sys_get_temp_dir() . '/ildis-peraturan-' . bin2hex(random_bytes(8));
        FileHelper::createDirectory($this->directory . '/dokumen');
        Yii::setAlias('@common/dokumen', $this->directory . '/dokumen');
        new Application([
            'id' => 'peraturan-workflow-test',
            'basePath' => dirname(__DIR__, 3),
            'vendorPath' => dirname(__DIR__, 4) . '/vendor',
            'components' => [
                'db' => ['class' => Connection::class, 'dsn' => 'sqlite::memory:'],
                'request' => ['cookieValidationKey' => 'test-only', 'scriptFile' => __FILE__, 'scriptUrl' => '/index.php'],
                'session' => ['class' => PeraturanTestSession::class],
                'user' => ['identityClass' => PeraturanTestIdentity::class, 'enableSession' => false],
            ],
        ]);
        Yii::$app->db->open();
        Yii::$app->db->pdo->sqliteCreateFunction('NOW', static function () { return date('Y-m-d H:i:s'); });
        Yii::$app->user->setIdentity(new PeraturanTestIdentity());
        // Sanitized schema metadata (no rows) - see backend/tests/_data/workflow_schema.php.
        $schema = require dirname(__DIR__, 2) . '/_data/workflow_schema.php';
        foreach ($schema as $entry) {
            [$table, $columnList] = explode(':', $entry, 2);
            $columns = [];
            foreach (explode(',', $columnList) as $column) {
                $notNull = substr($column, -1) === '!';
                $name = rtrim($column, '!?');
                if ($name === 'id') {
                    $columns[] = '"id" INTEGER PRIMARY KEY AUTOINCREMENT';
                } else {
                    $definition = '"' . $name . '" TEXT';
                    if ($notNull) {
                        $definition .= ' NOT NULL';
                    }
                    if ($name === 'is_publish') {
                        $definition .= ' DEFAULT 0';
                    }
                    $columns[] = $definition;
                }
            }
            Yii::$app->db->createCommand('CREATE TABLE "' . $table . '" (' . implode(',', $columns) . ')')->execute();
        }
        Yii::$app->db->createCommand()->insert('document_type', [
            'id' => 10, 'second_id' => 'test', 'parent_id' => 1, 'name' => 'Peraturan Menteri', 'singkatan' => 'PM',
        ])->execute();
        $this->controller = new PeraturanTestController('peraturan', Yii::$app);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        Yii::$app->request->setBodyParams([]);
        $_FILES = [];
        UploadedFile::reset();
    }

    protected function _after()
    {
        if ($this->previousApp === null) {
            return;
        }
        $_FILES = [];
        UploadedFile::reset();
        Yii::$app->db->close();
        Yii::$app = $this->previousApp;
        Yii::setAlias('@common/dokumen', $this->commonAlias);
        FileHelper::removeDirectory($this->directory);
    }

    public function testCreatePersistsDraftPdfAndAuditAtomically(): void
    {
        $this->postDocument(['is_publish' => 1, 'abstrak' => 'attacker.pdf']);
        $this->upload('DataLampiran', 'dokumen_lampiran', 'Peraturan asli.pdf', 'first');
        $result = $this->controller->actionCreate();
        $document = Peraturan::find()->one();
        $attachment = DataLampiran::find()->one();
        $this->assertSame($document->id, $result['redirect']['id']);
        $this->assertSame(0, (int) $document->is_publish);
        $this->assertSame('Aturan A & B', $document->judul);
        $this->assertNull($document->abstrak);
        $this->assertSame((int) $document->id, (int) $attachment->id_dokumen);
        $this->assertSame('Peraturan asli.pdf', $attachment->judul_lampiran);
        $this->assertNotSame('Peraturan asli.pdf', $attachment->dokumen_lampiran);
        $this->assertFileExists($this->directory . '/dokumen/' . $attachment->dokumen_lampiran);
        $this->assertNull($attachment->url_lampiran);
        $this->assertSame('PM', $document->singkatan_jenis);
        $this->assertNotEmpty($document->slug);
        $this->assertSame(1, (int) Yii::$app->db->createCommand('SELECT COUNT(*) FROM log_pustakawan')->queryScalar());
    }

    public function testAttachmentDatabaseFailureRollsBackMetadataAndNewFile(): void
    {
        Yii::$app->db->pdo->exec("CREATE TRIGGER reject_attachment BEFORE INSERT ON data_lampiran BEGIN SELECT RAISE(ABORT, 'forced failure'); END");
        $this->postDocument();
        $this->upload('DataLampiran', 'dokumen_lampiran');
        $result = $this->controller->actionCreate();
        $this->assertSame('create2', $result['view']);
        $this->assertSame(0, (int) Peraturan::find()->count());
        $this->assertSame([], glob($this->directory . '/dokumen/*.pdf'));
        $this->assertFalse(Yii::$app->session->hasFlash('success'));
    }

    public function testCreate2ProvidesTeuAndRollsBackInvalidTeu(): void
    {
        $get = $this->controller->actionCreate2();
        $this->assertInstanceOf(\backend\models\DataPengarang::class, $get['params']['teu']);
        $this->postDocument();
        $this->upload('DataLampiran', 'dokumen_lampiran');
        $result = $this->controller->actionCreate2();
        $this->assertSame('create', $result['view']);
        $this->assertTrue($result['params']['teu']->hasErrors());
        $this->assertSame(0, (int) Peraturan::find()->count());
        $this->assertSame([], glob($this->directory . '/dokumen/*.pdf'));
    }

    public function testReplacementUsesAttachmentIdAndPreservesOwner(): void
    {
        $documentId = $this->seedDocument();
        $first = $this->seedAttachment($documentId, 'first.pdf');
        $second = $this->seedAttachment($documentId, 'second.pdf');
        Yii::$app->request->setBodyParams(['DataLampiran' => ['id_dokumen' => 999, 'judul_lampiran' => 'New title']]);
        $this->upload('DataLampiran', 'dokumen_lampiran', 'replacement.pdf', 'replacement');
        $result = $this->controller->actionUbahLampiran($second);
        $changed = DataLampiran::findOne($second);
        $this->assertSame($documentId, (int) $changed->id_dokumen);
        $this->assertSame($documentId, (int) $result['redirect']['id']);
        $this->assertSame('first.pdf', DataLampiran::findOne($first)->dokumen_lampiran);
        $this->assertNotSame('second.pdf', $changed->dokumen_lampiran);
        $this->assertFileExists($this->directory . '/dokumen/second.pdf');
        $this->assertFileExists($this->directory . '/dokumen/' . $changed->dokumen_lampiran);
    }

    public function testReplacementFailureKeepsOldFileAndReference(): void
    {
        $documentId = $this->seedDocument();
        $id = $this->seedAttachment($documentId, 'old.pdf');
        Yii::$app->db->pdo->exec("CREATE TRIGGER reject_audit BEFORE INSERT ON log_pustakawan BEGIN SELECT RAISE(ABORT, 'forced audit failure'); END");
        Yii::$app->request->setBodyParams(['DataLampiran' => ['judul_lampiran' => 'New title']]);
        $this->upload('DataLampiran', 'dokumen_lampiran', 'new.pdf');
        $result = $this->controller->actionUbahLampiran($id);
        $this->assertSame('lampiran/update-lampiran', $result['view']);
        $this->assertSame('old.pdf', DataLampiran::findOne($id)->dokumen_lampiran);
        $this->assertFileExists($this->directory . '/dokumen/old.pdf');
        $this->assertSame(1, count(glob($this->directory . '/dokumen/*.pdf')));
    }

    public function testUpdatePreservesPdfAndPublishStatusAgainstPostedReferences(): void
    {
        $documentId = $this->seedDocument(1);
        $attachmentId = $this->seedAttachment($documentId, 'old.pdf');
        $this->postDocument(['is_publish' => 0, 'abstrak' => 'attacker.pdf', 'tipe_dokumen' => 4]);
        $params = Yii::$app->request->bodyParams;
        $params['DataLampiran'] = ['id_dokumen' => 999, 'dokumen_lampiran' => 'attacker.pdf', 'url_lampiran' => 'https://example.invalid'];
        Yii::$app->request->setBodyParams($params);
        $result = $this->controller->actionUpdate($documentId);
        $document = Peraturan::findOne($documentId);
        $attachment = DataLampiran::findOne($attachmentId);
        $this->assertArrayHasKey('redirect', $result);
        $this->assertSame(1, (int) $document->is_publish);
        $this->assertSame(1, (int) $document->tipe_dokumen);
        $this->assertNull($document->abstrak);
        $this->assertSame('old.pdf', $attachment->dokumen_lampiran);
        $this->assertSame($documentId, (int) $attachment->id_dokumen);
    }

    public function testMissingPdfAndInvalidTypeReturnValidationWithoutSuccess(): void
    {
        $documentId = $this->seedDocument();
        Yii::$app->request->setBodyParams(['DataLampiran' => ['judul_lampiran' => 'Missing PDF']]);
        $result = $this->controller->actionTambahLampiran($documentId);
        $this->assertTrue($result['params']['model']->hasErrors('dokumen_lampiran'));
        $this->assertSame(0, (int) DataLampiran::find()->count());
        $this->postDocument(['jenis_peraturan' => 'Invalid type']);
        $result = $this->controller->actionCreate();
        $this->assertTrue($result['params']['model']->hasErrors('jenis_peraturan'));
        $this->assertSame(1, (int) Peraturan::find()->count());
        $this->assertFalse(Yii::$app->session->hasFlash('success'));
    }

    public function testEachDownloadSelectsItsOwnAttachmentAndRejectsWrongOwner(): void
    {
        $documentId = $this->seedDocument();
        $first = $this->seedAttachment($documentId, 'first.pdf');
        $second = $this->seedAttachment($documentId, 'second.pdf');
        foreach ([$first => 'first.pdf', $second => 'second.pdf'] as $id => $filename) {
            // Each real request gets a fresh Response; reset the shared one between iterations.
            Yii::$app->response->headers->removeAll();
            $response = $this->controller->actionDownload($documentId, null, $id);
            $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
            $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
            $this->assertStringContainsString($filename, $response->headers->get('Content-Disposition'));
            // sendStreamAsFile leaves the handle at EOF after measuring; rewind to the range start.
            fseek($response->stream[0], $response->stream[1]);
            $this->assertSame(file_get_contents($this->directory . '/dokumen/' . $filename), stream_get_contents($response->stream[0]));
            fclose($response->stream[0]);
            $response->stream = null;
        }
        $otherDocument = $this->seedDocument();
        $this->expectException(NotFoundHttpException::class);
        $this->controller->actionDownload($otherDocument, null, $first);
    }

    public function testMissingAttachmentReturns404(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->controller->actionUbahLampiran(999999);
    }

    public function testUnpublishIsLoggedAndRemovesPublicationFlag(): void
    {
        $documentId = $this->seedDocument(1);
        $this->controller->actionInactive($documentId);
        $this->assertSame(0, (int) Peraturan::findOne($documentId)->is_publish);
        $this->assertSame('Batalkan Publikasi', Yii::$app->db->createCommand('SELECT aksi FROM log_pustakawan')->queryScalar());
    }

    private function postDocument(array $overrides = []): void
    {
        Yii::$app->request->setBodyParams(['Peraturan' => array_merge([
            'jenis_peraturan' => '10', 'bentuk_peraturan' => 'Peraturan Menteri', 'nomor_peraturan' => '7',
            'tahun_terbit' => '2026', 'tanggal_penetapan' => '2026-10-26', 'judul' => 'Aturan A & B',
        ], $overrides)]);
    }

    private function seedDocument(int $published = 0): int
    {
        Yii::$app->db->createCommand()->insert('document', [
            'tipe_dokumen' => 1, 'judul' => 'Initial document', 'jenis_peraturan' => 'Peraturan Menteri',
            'bentuk_peraturan' => 'Peraturan Menteri', 'nomor_peraturan' => '1', 'tahun_terbit' => '2026',
            'tanggal_penetapan' => '2026-10-26', 'is_publish' => $published,
        ])->execute();
        return (int) Yii::$app->db->lastInsertID;
    }

    private function seedAttachment(int $documentId, string $filename): int
    {
        file_put_contents($this->directory . '/dokumen/' . $filename, $this->pdf($filename));
        Yii::$app->db->createCommand()->insert('data_lampiran', [
            'id_dokumen' => $documentId, 'judul_lampiran' => $filename, 'dokumen_lampiran' => $filename,
        ])->execute();
        return (int) Yii::$app->db->lastInsertID;
    }

    private function upload(string $model, string $attribute, string $name = 'upload.pdf', string $marker = 'test'): void
    {
        $path = $this->directory . '/upload-' . bin2hex(random_bytes(5));
        file_put_contents($path, $this->pdf($marker));
        $_FILES[$model] = [
            'name' => [$attribute => $name], 'type' => [$attribute => 'application/pdf'],
            'tmp_name' => [$attribute => $path], 'error' => [$attribute => UPLOAD_ERR_OK],
            'size' => [$attribute => filesize($path)],
        ];
        UploadedFile::reset();
    }

    private function pdf(string $marker): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n% " . $marker . "\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
    }
}

class PeraturanTestController extends PeraturanController
{
    public function render($view, $params = [])
    {
        return ['view' => $view, 'params' => $params];
    }

    public function redirect($url, $statusCode = 302)
    {
        return ['redirect' => $url];
    }
}

class PeraturanTestSession extends Component
{
    private $flashes = [];

    public function open()
    {
        return true;
    }

    public function close()
    {
        return true;
    }

    public function setFlash($key, $value = true, $removeAfterAccess = true)
    {
        $this->flashes[$key] = $value;
    }

    public function hasFlash($key)
    {
        return isset($this->flashes[$key]);
    }
}

class PeraturanTestIdentity implements IdentityInterface
{
    public $username = 'test-operator';
    public static function findIdentity($id) { return new self(); }
    public static function findIdentityByAccessToken($token, $type = null) { return null; }
    public function getId() { return 123; }
    public function getAuthKey() { return 'test-only'; }
    public function validateAuthKey($authKey) { return $authKey === 'test-only'; }
}
