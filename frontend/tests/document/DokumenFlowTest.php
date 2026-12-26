<?php

namespace frontend\tests\document;

use Codeception\Test\Unit;
use frontend\controllers\DokumenController;
use frontend\models\Dokumen;
use frontend\models\DokumenSearch;
use Yii;
use yii\db\Connection;
use yii\web\Application;
use yii\web\NotFoundHttpException;

/** Regression tests use an isolated in-memory database, never the configured application database. */
class DokumenFlowTest extends Unit
{
    private $previousApp;
    private $previousCommon;
    private $storage;

    protected function _before()
    {
        $this->previousApp = Yii::$app;
        $this->previousCommon = Yii::getAlias('@common/dokumen');
        $this->storage = sys_get_temp_dir() . '/ildis-frontend-' . bin2hex(random_bytes(6));
        mkdir($this->storage . '/dokumen', 0777, true);
        Yii::setAlias('@common/dokumen', $this->storage . '/dokumen');
        new Application([
            'id' => 'document-flow-test',
            'basePath' => dirname(__DIR__, 2),
            'components' => [
                'db' => ['class' => Connection::class, 'dsn' => 'sqlite::memory:'],
                'request' => ['cookieValidationKey' => 'document-flow-test', 'scriptFile' => __FILE__,
                    'scriptUrl' => '/index.php'],
                'user' => ['identityClass' => 'common\models\User', 'enableSession' => false],
            ],
        ]);
        $columns = ['id INTEGER PRIMARY KEY', 'is_publish INTEGER', 'tipe_dokumen INTEGER',
            'dokumen_type_id INTEGER', 'daerah INTEGER', 'hit_see INTEGER', 'hit_download INTEGER'];
        foreach ((new DokumenSearch())->rules() as $rule) {
            foreach ($rule[0] as $attribute) {
                if (!in_array($attribute, ['id', 'tipe_dokumen', 'dokumen_type_id', 'daerah', 'hit_see',
                    'hit_download', 'subyek', 'nama_pengarang'], true)) {
                    $columns[$attribute] = '"' . $attribute . '" TEXT';
                }
            }
        }
        Yii::$app->db->createCommand('CREATE TABLE document (' . implode(', ', $columns) . ')')->execute();
        Yii::$app->db->createCommand('CREATE TABLE data_subyek (id INTEGER PRIMARY KEY, id_dokumen INTEGER, subyek TEXT)')->execute();
        Yii::$app->db->createCommand('CREATE TABLE pengarang (id INTEGER PRIMARY KEY, name TEXT)')->execute();
        Yii::$app->db->createCommand('CREATE TABLE data_pengarang (id INTEGER PRIMARY KEY, id_dokumen INTEGER, nama_pengarang INTEGER)')->execute();
        Yii::$app->db->createCommand('CREATE TABLE document_type (id INTEGER PRIMARY KEY, parent_id INTEGER, name TEXT, document_group_label TEXT, slug TEXT)')->execute();
        Yii::$app->db->createCommand('CREATE TABLE data_lampiran (id INTEGER PRIMARY KEY, id_dokumen INTEGER, judul_lampiran TEXT, dokumen_lampiran TEXT, urutan INTEGER)')->execute();
        Yii::$app->db->createCommand('ALTER TABLE data_lampiran ADD COLUMN akses_lampiran TEXT')->execute();
        Yii::$app->db->createCommand('ALTER TABLE data_lampiran ADD COLUMN pembatasan_lampiran TEXT')->execute();
        Yii::$app->db->createCommand('CREATE TABLE peraturan_terkait (id INTEGER PRIMARY KEY, id_dokumen INTEGER)')->execute();
        Yii::$app->db->createCommand('CREATE TABLE document_terkait (id INTEGER PRIMARY KEY, id_dokumen INTEGER)')->execute();
        Yii::$app->db->createCommand('CREATE TABLE data_status (id INTEGER PRIMARY KEY, id_dokumen INTEGER)')->execute();
        foreach ([
            [1, 1, 1, 'Peraturan A', 'PERATURAN REKTOR', '2026', '1', 'Berlaku'],
            [2, 0, 1, 'Draft rahasia', 'PERATURAN REKTOR', '2026', '2', 'Berlaku'],
            [3, 1, 2, 'Buku Hukum', 'BUKU HUKUM', '2025', null, null],
            [4, 1, 2, 'Naskah Akademik', 'NASKAH AKADEMIK', '2026', null, null],
            [5, 0, 2, 'Naskah Draft', 'NASKAH AKADEMIK', '2026', null, null],
            [6, 1, 3, 'Artikel', 'ARTIKEL', '2024', null, null],
            [7, 1, 4, 'Putusan', 'PUTUSAN', '2024', null, null],
        ] as $row) {
            Yii::$app->db->createCommand()->insert('document', array_combine(
                ['id', 'is_publish', 'tipe_dokumen', 'judul', 'jenis_peraturan', 'tahun_terbit', 'nomor_peraturan', 'status'], $row
            ))->execute();
        }
        Yii::$app->db->createCommand()->insert('document_type', ['id' => 10, 'parent_id' => 2,
            'name' => 'NASKAH AKADEMIK', 'document_group_label' => 'legislation_formation'])->execute();
        Yii::$app->db->createCommand()->batchInsert('data_subyek', ['id_dokumen', 'subyek'],
            [[1, 'Hukum pendidikan'], [1, 'Hukum pendidikan tinggi'], [2, 'Hukum pendidikan']])->execute();
        Yii::$app->db->createCommand()->batchInsert('pengarang', ['id', 'name'], [[1, 'Rektor'], [2, 'Rektor II']])->execute();
        Yii::$app->db->createCommand()->batchInsert('data_pengarang', ['id_dokumen', 'nama_pengarang'], [[1, 1], [1, 2]])->execute();
        Yii::$app->db->createCommand()->batchInsert('data_lampiran', ['id', 'id_dokumen', 'judul_lampiran', 'dokumen_lampiran', 'urutan'],
            [[11, 1, 'Utama', 'first.pdf', 1], [12, 1, 'Tambahan', 'second.pdf', 2], [21, 2, 'Draft', 'draft.pdf', 1]])->execute();
        Yii::$app->db->createCommand()->batchInsert('data_lampiran',
            ['id', 'id_dokumen', 'judul_lampiran', 'dokumen_lampiran', 'urutan', 'akses_lampiran'],
            [[31, 1, 'Terbatas', 'restricted.pdf', 3, 'restricted']])->execute();
        foreach (['first.pdf', 'second.pdf', 'draft.pdf'] as $filename) {
            file_put_contents($this->storage . '/dokumen/' . $filename, "%PDF-1.4\n" . $filename . "\n%%EOF");
        }
        file_put_contents($this->storage . '/dokumen/restricted.pdf', "%PDF-1.4\nrestricted.pdf\n%%EOF");
    }

    protected function _after()
    {
        $stream = Yii::$app->response->stream;
        if (is_array($stream) && is_resource($stream[0])) {
            fclose($stream[0]);
        }
        foreach (glob($this->storage . '/dokumen/*') as $path) {
            unlink($path);
        }
        rmdir($this->storage . '/dokumen');
        rmdir($this->storage);
        Yii::$app->db->close();
        Yii::$app = $this->previousApp;
        Yii::setAlias('@common/dokumen', $this->previousCommon);
    }

    public function testPublishedOnlyAndCategoryCannotBeOverridden()
    {
        $search = new DokumenSearch(['tipe_dokumen' => Dokumen::TYPE_PERATURAN]);
        $provider = $search->search(['DokumenSearch' => ['tipe_dokumen' => '2', 'is_publish' => '0']]);
        $this->assertSame([1], array_map('intval', $provider->query->select('document.id')->column()));
    }

    public function testAuthorAndSubjectFiltersDoNotDuplicateResults()
    {
        $provider = (new DokumenSearch())->search(['DokumenSearch' => ['subyek' => 'Hukum',
            'nama_pengarang' => 'Rektor', 'judul' => 'Peraturan', 'jenis_peraturan' => 'PERATURAN REKTOR',
            'tahun_terbit' => '2026', 'nomor_peraturan' => '1', 'status' => 'Berlaku']]);
        $this->assertSame(1, (int) $provider->getTotalCount());
        $this->assertSame(1, (int) $provider->getModels()[0]->id);
    }

    public function testInvalidArraysAndDatesReturnEmptyResults()
    {
        foreach ([['judul' => ['injected']], ['subyek' => ['injected']], ['tanggal_penetapan' => 'not-a-date']] as $filters) {
            $search = new DokumenSearch();
            $this->assertSame(0, (int) $search->search(['DokumenSearch' => $filters])->getTotalCount());
            $this->assertTrue($search->hasErrors());
        }
        $search = new DokumenSearch();
        $this->assertSame(0, (int) $search->search(['DokumenSearch' => 'invalid'])->getTotalCount());
    }

    public function testPdfAvailabilityFilterUsesRealAttachmentsOnly()
    {
        $withPdf = (new DokumenSearch())->search(['DokumenSearch' => ['pdf' => '1']]);
        $this->assertSame([1], array_map('intval', $withPdf->query->select('document.id')->column()));

        $withoutPdf = (new DokumenSearch())->search(['DokumenSearch' => ['pdf' => '0']]);
        $this->assertSame([3, 4, 6, 7], array_map('intval', $withoutPdf->query->select('document.id')->column()));

        $both = (new DokumenSearch())->search(['DokumenSearch' => ['pdf' => '1', 'tahun_terbit' => '2026']]);
        $this->assertSame([1], array_map('intval', $both->query->select('document.id')->column()));

        $this->assertSame(0, (int) (new DokumenSearch())->search(['DokumenSearch' => ['pdf' => '9']])->getTotalCount());
    }

    public function testFormationAndMonographsStaySeparateAndPublished()
    {
        $formation = (new DokumenSearch())->searchByTypeNames(['NASKAH AKADEMIK'], ['DokumenSearch' => ['tipe_dokumen' => '1']]);
        $this->assertSame([4], array_map('intval', $formation->query->select('document.id')->column()));
        $books = (new DokumenSearch(['tipe_dokumen' => Dokumen::TYPE_MONOGRAFI]))->search([]);
        $this->assertSame([3], array_map('intval', $books->query->select('document.id')->column()));
        $this->assertSame(0, (int) (new DokumenSearch())->searchByTypeNames([], [])->getTotalCount());
    }

    public function testPaginationAndSortRemainStable()
    {
        $provider = (new DokumenSearch())->search([]);
        $provider->pagination->pageSize = 2;
        $provider->pagination->page = 0;
        $this->assertSame(5, (int) $provider->getTotalCount());
        $this->assertSame([4, 1], array_map(static function ($model) { return (int) $model->id; }, $provider->getModels()));
        $provider->pagination->page = 1;
        $provider->refresh();
        $this->assertSame([3, 7], array_map(static function ($model) { return (int) $model->id; }, $provider->getModels()));
    }

    public function testDocumentRelationsUseCorrectKeys()
    {
        $model = Dokumen::findOne(1);
        // Two public attachments plus the restricted fixture.
        $this->assertCount(3, $model->attachments);
        $this->assertCount(2, $model->subjects);
        $this->assertCount(2, $model->authors);
    }

    public function testEachAttachmentDownloadsIndependently()
    {
        $controller = new DokumenController('dokumen', Yii::$app);
        $response = $controller->actionDownload(1, null, 12);
        $this->assertStringContainsString('second.pdf', $response->headers->get('Content-Disposition'));
        fclose($response->stream[0]);
        Yii::$app->set('response', new \yii\web\Response());
        $response = $controller->actionDownload(1, null, 11);
        $this->assertStringContainsString('first.pdf', $response->headers->get('Content-Disposition'));
        $this->assertSame(2, (int) Dokumen::findOne(1)->hit_download);
    }

    public function testPreviewIsInlineAndDoesNotIncrementDownloads()
    {
        $response = (new DokumenController('dokumen', Yii::$app))->actionPreview(1, 12);
        $this->assertStringStartsWith('inline;', $response->headers->get('Content-Disposition'));
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame(0, (int) Dokumen::findOne(1)->hit_download);
    }

    public function testDraftAndForeignAttachmentCannotBeDownloaded()
    {
        $controller = new DokumenController('dokumen', Yii::$app);
        foreach ([[2, null, null], ['draft.pdf', null, null], ['draft.pdf', 2, null], [1, null, 21]] as $args) {
            try {
                $controller->actionDownload(...$args);
                $this->fail('Private or foreign attachment was served.');
            } catch (NotFoundHttpException $exception) {
                $this->assertSame(404, $exception->statusCode);
            }
        }
    }

    public function testMissingFileAndTraversalDoNotIncrementCounter()
    {
        unlink($this->storage . '/dokumen/first.pdf');
        $controller = new DokumenController('dokumen', Yii::$app);
        foreach ([['../second.pdf', 1], ['first.pdf', 1], [999999, null]] as $args) {
            try {
                $controller->actionDownload(...$args);
                $this->fail('Missing/invalid file was served.');
            } catch (NotFoundHttpException $exception) {
                $this->assertSame(404, $exception->statusCode);
            }
        }
        $this->assertSame(0, (int) Dokumen::findOne(1)->hit_download);
    }

    public function testLegacyFilenameRequiresPublishedDatabaseOwner()
    {
        $response = (new DokumenController('dokumen', Yii::$app))->actionDownload('second.pdf');
        $this->assertStringContainsString('second.pdf', $response->headers->get('Content-Disposition'));
        Yii::$app->db->createCommand()->update('document', ['is_publish' => 0], ['id' => 1])->execute();
        $this->expectException(NotFoundHttpException::class);
        (new DokumenController('dokumen', Yii::$app))->actionPreview(1, 12);
    }

    public function testRestrictedAttachmentIsNeverServedAnonymously()
    {
        $controller = new DokumenController('dokumen', Yii::$app);
        $this->assertSame('restricted', \frontend\models\DataLampiran::findOne(31)->akses_lampiran);
        foreach ([[1, null, 31], ['restricted.pdf', 1, null], ['restricted.pdf', null, null]] as $args) {
            try {
                $controller->actionDownload(...$args);
                $this->fail('Restricted attachment was served: ' . json_encode($args));
            } catch (NotFoundHttpException $exception) {
                $this->assertSame(404, $exception->statusCode);
            }
        }
        $row = \frontend\models\DataLampiran::findOne(31);
        $this->assertNotFalse(\frontend\models\DataLampiran::find()->where(['id' => 31])->exists(), json_encode($row ? $row->getAttributes() : null));
        $this->assertFalse($row->isPubliclyAccessible(), json_encode($row->getAttributes()));
        $this->assertSame('restricted', $row->akses_lampiran);
        try {
            $controller->actionPreview(1, 31);
            $this->fail('Restricted attachment preview was served.');
        } catch (NotFoundHttpException $exception) {
            $this->assertSame(404, $exception->statusCode);
        }
        // The default attachment of the document stays the first public one.
        $response = $controller->actionPreview(1);
        $this->assertStringContainsString('first.pdf', $response->headers->get('Content-Disposition'));
        fclose($response->stream[0]);
        Yii::$app->set('response', new \yii\web\Response());
    }

    public function testRestrictedAttachmentIsNotAdvertisedInViews()
    {
        $html = (new DokumenController('dokumen', Yii::$app))->renderPartial('view', ['model' => Dokumen::findOne(1)]);
        $this->assertStringContainsString('Akses terbatas', $html);
        $this->assertStringNotContainsString('attachmentId=31', $html);
        $this->assertStringNotContainsString('restricted.pdf', $html);
    }

    public function testDetailViewPreservesPreviewAndProvidesEachAttachmentLink()
    {
        Yii::$app->db->createCommand()->update('document', ['judul' => '<script>alert(1)</script>'], ['id' => 1])->execute();
        $html = (new DokumenController('dokumen', Yii::$app))->renderPartial('view', ['model' => Dokumen::findOne(1)]);
        $this->assertStringContainsString('<iframe', $html);
        $this->assertStringContainsString('attachmentId=11', $html);
        $this->assertStringContainsString('attachmentId=12', $html);
        $this->assertStringContainsString('Lampiran Dokumen', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertSame(false, strpos($html, '<script>alert(1)</script>'));
    }

    public function testProductViewRendersDatabaseTypeNamesAndValidationErrors()
    {
        Yii::$app->db->createCommand()->insert('document_type', ['id' => 20, 'parent_id' => 1,
            'name' => 'Peraturan Rektor'])->execute();
        $search = new DokumenSearch(['tipe_dokumen' => Dokumen::TYPE_PERATURAN]);
        $provider = $search->search(['DokumenSearch' => ['judul' => ['invalid']]]);
        $html = (new DokumenController('dokumen', Yii::$app))->renderPartial('index-peraturan', [
            'searchModel' => $search, 'dataProvider' => $provider,
        ]);
        $this->assertStringContainsString('value="Peraturan Rektor"', $html);
        $this->assertStringContainsString('Judul must be a string.', $html);
        $this->assertStringContainsString('peraturan-hero', $html);
    }

    public function testLegacyCatalogActionsRedirectToCanonicalCatalog()
    {
        Yii::$app->request->setQueryParams(['DokumenSearch' => ['tahun_terbit' => '2026']]);
        $controller = new DokumenController('dokumen', Yii::$app);

        $actions = ['peraturan', 'monografi', 'artikel', 'putusan', 'uu', 'buku', 'majalah',
            'ma', 'inggris', 'berlaku', 'tberlaku'];
        foreach ($actions as $action) {
            $response = $controller->{'action' . ucfirst($action)}();
            $location = urldecode((string) $response->headers->get('Location'));
            $this->assertSame(301, $response->statusCode, $action);
            $this->assertStringContainsString('dokumen/index', $location, $action);
            $this->assertStringContainsString('tahun_terbit', $location, $action);
            Yii::$app->set('response', new \yii\web\Response());
        }

        $response = $controller->actionIndex2(3);
        $location = urldecode((string) $response->headers->get('Location'));
        $this->assertSame(301, $response->statusCode);
        $this->assertStringContainsString('bentuk_peraturan', $location);
        $this->assertStringNotContainsString('id=3', $location);
    }
}
