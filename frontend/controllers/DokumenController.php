<?php

namespace frontend\controllers;

use common\components\DocumentCounter;
use common\components\DocumentGroup;
use common\components\SafeDownload;
use frontend\models\DataLampiran;
use frontend\models\DocumentType;
use Yii;
use frontend\models\Dokumen;
use frontend\models\DokumenSearch;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\filters\VerbFilter;
use yii\filters\AccessControl;

/**
 * DokumenController implements the CRUD actions for Dokumen model.
 */
class DokumenController extends Controller
{
    /**
     * @inheritdoc
     */
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::className(),
                'only' => ['create', 'update', 'delete'],
                'rules' => [
                    [
                        'actions' => ['create', 'update', 'delete'],
                        'allow' => true,
                        'roles' => ['@'],
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::className(),
                'actions' => [
                    'delete' => ['POST'],
                ],
            ],
        ];
    }

    /**
     * Lists all Dokumen models.
     * @return mixed
     */
    public function actionIndex()
    {
        $searchModel = new DokumenSearch();
        $dataProvider = $searchModel->search(Yii::$app->request->queryParams);
        
        return $this->render('index', [
            'searchModel' => $searchModel,
            'dataProvider' => $dataProvider,
        ]);
    }

    public function actionIndex2($id)
    {
        return $this->redirectToCatalog((int) $id);
    }

    public function actionPeraturan()
    {
        return $this->redirectToCatalog();
    }

    public function actionMonografi()
    {
        return $this->redirectToCatalog();
    }

    public function actionArtikel()
    {
        return $this->redirectToCatalog();
    }

    public function actionPutusan()
    {
        return $this->redirectToCatalog();
    }

    public function actionLegislationFormation($slug = null)
    {
        $group = DocumentGroup::LEGISLATION_FORMATION;
        $type = $slug ? DocumentType::findBySlugInGroup($slug, $group) : null;

        if ($slug !== null && $slug !== '' && $type === null) {
            throw new NotFoundHttpException('Tipe dokumen tidak ditemukan.');
        }

        $searchModel = new DokumenSearch();
        $typeNames = $type
            ? $type->descendantTypeNames()
            : DocumentType::groupTypeNames($group);
        $dataProvider = $searchModel->searchByTypeNames(
            $typeNames,
            Yii::$app->request->queryParams
        );

        return $this->render('index-legislation-formation', [
            'searchModel' => $searchModel,
            'dataProvider' => $dataProvider,
            'currentType' => $type,
        ]);
    }
    
    public function actionUu()
    {
        return $this->redirectToCatalog();
    }

    public function actionBuku()
    {
        return $this->redirectToCatalog();
    }

    public function actionMajalah()
    {
        return $this->redirectToCatalog();
    }

    public function actionMa()
    {
        return $this->redirectToCatalog();
    }

     public function actionInggris()
    {
        return $this->redirectToCatalog();
    }
    
     public function actionBerlaku()
    {
        return $this->redirectToCatalog();
    }

     public function actionTberlaku()
    {
        return $this->redirectToCatalog();
    }

    /**
     * Legacy catalogue entry points now 301 to the single canonical
     * /dokumen catalogue. Filters are preserved so old bookmarks keep
     * narrowing the result instead of silently resetting.
     */
    private function redirectToCatalog(?int $bentukPeraturan = null)
    {
        $params = Yii::$app->request->queryParams;
        if ($bentukPeraturan !== null) {
            unset($params['id']);
            if ($bentukPeraturan > 0) {
                $params['DokumenSearch']['bentuk_peraturan'] = $bentukPeraturan;
            }
        }

        return $this->redirect(array_merge(['/dokumen/index'], $params), 301);
    }
    
    /**
     * Displays a single Dokumen model.
     * @param integer $id
     * @return mixed
     */
    public function actionView($id, $slug = null)
    {
        $model = $this->findModel($id);
        DocumentCounter::recordView((int) $model->id);
        $documentStats = DocumentCounter::getCounts((int) $model->id);

        if ($slug !== null && $slug !== $model->getUrlSlug()) {
            return $this->redirect(['/dokumen/view', 'id' => $model->id, 'slug' => $model->getUrlSlug()], 301);
        }

        $title = $model->judul;
        $deskripsi = $model->abstrak ? strip_tags($model->abstrak) : $model->judul;
        $canonicalUrl = Yii::$app->urlManager->createAbsoluteUrl(['/dokumen/view', 'id' => $model->id, 'slug' => $model->getUrlSlug()]);

        // Dynamic meta description and canonical (the layout renders them once).
        $this->view->params['description'] = mb_substr($deskripsi, 0, 160);
        $this->view->params['canonical'] = $canonicalUrl;

        $jenisperaturan = DocumentType::find()->where(['singkatan' => $model->singkatan_jenis])->one();
        if (!empty($jenisperaturan)) {
            $keywords = [
                $jenisperaturan->singkatan . ' Nomor ' . $model->nomor_peraturan . ' Tahun ' . $model->tahun_terbit,
                $jenisperaturan->singkatan . ' No. ' . $model->nomor_peraturan . ' Tahun ' . $model->tahun_terbit,
                $jenisperaturan->singkatan . ' ' . $model->nomor_peraturan . ' ' . $model->tahun_terbit,
                $jenisperaturan->singkatan . ' ' . $model->nomor_peraturan . '/' . $model->tahun_terbit,
                $jenisperaturan->singkatan . '-' . $model->nomor_peraturan . '-' . $model->tahun_terbit,
                $jenisperaturan->singkatan . '-no-' . $model->nomor_peraturan . '-tahun-' . $model->tahun_terbit,
            ];
        }

        // Open Graph tags (keyed so the layout can never emit duplicates).
        $this->view->registerMetaTag(['property' => 'og:title', 'content' => $title], 'og:title');
        $this->view->registerMetaTag(['property' => 'og:description', 'content' => mb_substr($deskripsi, 0, 200)], 'og:description');
        $this->view->registerMetaTag(['property' => 'og:url', 'content' => $canonicalUrl], 'og:url');
        $this->view->registerMetaTag(['property' => 'og:type', 'content' => 'article'], 'og:type');
        $this->view->registerMetaTag(['property' => 'og:site_name', 'content' => 'JDIH UPNVJT'], 'og:site_name');

        // Twitter Card tags
        $this->view->registerMetaTag(['name' => 'twitter:card', 'content' => 'summary'], 'twitter:card');
        $this->view->registerMetaTag(['name' => 'twitter:title', 'content' => $title], 'twitter:title');
        $this->view->registerMetaTag(['name' => 'twitter:description', 'content' => mb_substr($deskripsi, 0, 200)], 'twitter:description');
        $this->view->registerMetaTag(['name' => 'twitter:url', 'content' => $canonicalUrl], 'twitter:url');

        // Structured Data (Schema.org) for Legal Document
        $structuredData = [
            '@context' => 'https://schema.org',
            '@type' => 'Legislation',
            'name' => $model->judul,
            'url' => $canonicalUrl,
        ];

        if (!empty($model->nomor_peraturan)) {
            $structuredData['legislationIdentifier'] = $model->nomor_peraturan;
        }
        if (!empty($model->tanggal_penetapan)) {
            $structuredData['datePublished'] = date('Y-m-d', strtotime($model->tanggal_penetapan));
        }
        if (!empty($model->abstrak)) {
            $structuredData['abstract'] = strip_tags($model->abstrak);
        }
        if (!empty($model->jenis_peraturan)) {
            $structuredData['legislationType'] = $model->jenis_peraturan;
        }

        $this->view->params['structuredData'] = $structuredData;

        $viewParams = [
            'model' => $model,
            'title' => $title,
            'deskripsi' => $deskripsi,
            'documentStats' => $documentStats,
        ];

        switch ($model->tipe_dokumen) {
            case Dokumen::TYPE_PERATURAN:
                $viewParams['keywords'] = $keywords ?? [];
                return $this->render('view-peraturan', $viewParams);

            case Dokumen::TYPE_MONOGRAFI:
                return $this->render('view-monografi', $viewParams);

            case Dokumen::TYPE_ARTIKEL:
                return $this->render('view-artikel', $viewParams);

            case Dokumen::TYPE_PUTUSAN:
                return $this->render('view-putusan', $viewParams);
        }
    }

    /**
     * Finds the Dokumen model based on its primary key value.
     * If the model is not found, a 404 HTTP exception will be thrown.
     * @param integer $id
     * @return Dokumen the loaded model
     * @throws NotFoundHttpException if the model cannot be found
     */
    protected function findModel($id)
    {
        if (!is_scalar($id) || !preg_match('/^[1-9][0-9]*$/D', (string) $id)) {
            throw new NotFoundHttpException('Dokumen tidak ditemukan.');
        }

        $model = Dokumen::find()->where(['id' => $id, 'is_publish' => 1])->one();
        if ($model === null) {
            throw new NotFoundHttpException('Dokumen tidak ditemukan atau belum dipublikasikan.');
        }

        return $model;
    }


    public function actionJenis($id)
    {
        Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        // Accept only positive decimal integers that fit the 32-bit integer
        // column. Casting an arbitrarily long digit string saturates to
        // PHP_INT_MAX and overflows the bound parameter. Input is NOT trimmed:
        // surrounding whitespace is a malformed id and must be rejected.
        $normalized = is_scalar($id) ? (string) $id : '';
        $tooLarge = strlen($normalized) === 10 && strcmp($normalized, '2147483647') > 0;
        if ($tooLarge || !preg_match('/^[1-9][0-9]{0,9}$/D', $normalized)) {
            return [];
        }
        $rows = \frontend\models\DokumenHukum::find()->where(['parent_id' => (int) $normalized])->all();
        $result = [];
        foreach ($rows as $branch) {
            $result[] = ['id' => $branch->id, 'name' => $branch->name];
        }
        return $result;
    }

    public function actionPreview($id, $attachmentId = null)
    {
        $model = $this->findModel($id);
        $attachment = $this->findAttachment($model->id, $attachmentId);
        if (strtolower(pathinfo($attachment->dokumen_lampiran, PATHINFO_EXTENSION)) !== 'pdf') {
            throw new NotFoundHttpException('PDF tidak ditemukan.');
        }

        return SafeDownload::sendDocument($attachment->dokumen_lampiran, true);
    }

    /** Accept a document ID, or a legacy filename after checking its published owner. */
    public function actionDownload($id, $docId = null, $attachmentId = null)
    {
        if ($docId === null && is_scalar($id) && ctype_digit((string) $id)) {
            $model = $this->findModel($id);
            $filename = $this->findAttachment($model->id, $attachmentId)->dokumen_lampiran;
        } else {
            if (!is_string($id) || $id === '' || preg_match('~[\\\\/\x00]~', $id)) {
                throw new NotFoundHttpException('File tidak ditemukan.');
            }
            if ($docId === null) {
                // Keep old public links working, but never infer ownership from the filesystem.
                $docId = DataLampiran::find()->alias('attachment')->select('attachment.id_dokumen')
                    ->innerJoin('document', '[[document.id]] = [[attachment.id_dokumen]]')
                    ->where(['attachment.dokumen_lampiran' => $id, 'document.is_publish' => 1])->scalar();
                if (!$docId) {
                    $docId = Dokumen::find()->select('id')->where(['abstrak' => $id, 'is_publish' => 1])->scalar();
                }
            }
            $model = $this->findModel($docId);
            DocumentCounter::assertFileBelongsToDocument((int) $model->id, $id);
            // Attachment-level privacy also applies to legacy filename links.
            if (!DocumentCounter::fileIsPubliclyServable((int) $model->id, $id)) {
                throw new NotFoundHttpException('File tidak ditemukan.');
            }
            $filename = $id;
        }

        $response = SafeDownload::sendDocument($filename);
        DocumentCounter::recordDownload((int) $model->id);
        return $response;
    }

    private function findAttachment($documentId, $attachmentId = null): DataLampiran
    {
        $query = DataLampiran::find()->where(['id_dokumen' => $documentId])
            ->andWhere(['not', ['dokumen_lampiran' => null]])
            ->andWhere(['<>', 'dokumen_lampiran', ''])
            ->orderBy(['urutan' => SORT_ASC, 'id' => SORT_ASC]);
        if ($attachmentId !== null) {
            if (!is_scalar($attachmentId) || !preg_match('/^[1-9][0-9]*$/D', (string) $attachmentId)) {
                throw new NotFoundHttpException('Lampiran tidak ditemukan.');
            }
            $query->andWhere(['id' => $attachmentId]);
        }
        $attachment = $query->one();
        if ($attachment === null) {
            throw new NotFoundHttpException('Lampiran tidak ditemukan.');
        }
        // Restricted originals (personal data) are never served anonymously.
        // Authorized administrators use the backend RBAC routes. 404 keeps the
        // existence of the attachment from being disclosed.
        if (!$attachment->isPubliclyAccessible()) {
            throw new NotFoundHttpException('Lampiran tidak ditemukan.');
        }
        return $attachment;
    }
}
