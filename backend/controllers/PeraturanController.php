<?php

namespace backend\controllers;

use Yii;
use backend\models\DokumenJdih;
use backend\models\Peraturan;
use backend\models\Pengarang;
use backend\models\LogPustakawan;
use common\components\DateHelper;
use common\components\DocumentStorage;
use backend\models\JenisPeraturan;
use backend\models\DataPengarang;
use backend\models\DataSubyek;
use backend\models\DataStatus;
use backend\models\Abstrak;
use backend\models\DataLampiran;
use backend\models\HasilUjiMateri;
use backend\models\DokumenTerkait;
use backend\models\PeraturanTerkait;
use backend\models\PeraturanSearch;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\filters\VerbFilter;
use yii\web\UploadedFile;
use backend\web\components\FileHelper;
use common\components\SafeDownload;
use yii\data\ActiveDataProvider;
use yii\helpers\Json;
use yii\helpers\Html;
use kartik\mpdf\Pdf;


/**
 * PeraturanController implements the CRUD actions for Peraturan model.
 */
class PeraturanController extends Controller
{
    /**
     * @inheritdoc
     */
    public function behaviors()
    {
        return [
            'verbs' => [
                'class' => VerbFilter::className(),
                'actions' => [
                    'delete' => ['POST'],
                    'hapus-lampiran' => ['POST'],
                    'hapus-abstrak' => ['POST'],
                    'inactive' => ['POST'],
                ],
            ],
        ];
    }


    /**
     * Lists all Peraturan models.
     * @return mixed
     */
    public function actionIndex()
    {
        $searchModel = new PeraturanSearch();
        $dataProvider = $searchModel->search(Yii::$app->request->queryParams);

        return $this->render('index', [
            'searchModel' => $searchModel,
            'dataProvider' => $dataProvider,
        ]);
    }

    /**
     * Displays a single Peraturan model.
     * @param integer $id
     * @return mixed
     */
    public function actionView($id)
    {

        $teu = new ActiveDataProvider([
            'query' => DataPengarang::find()->where(['id_dokumen' => $id]),
            'pagination' => ['pageSize' => 10]
        ]);

        $subyek = new ActiveDataProvider([
            'query' => DataSubyek::find()->where(['id_dokumen' => $id]),
            'pagination' => ['pageSize' => 10]
        ]);

        $lampiran = new ActiveDataProvider([
            'query' => DataLampiran::find()->where(['id_dokumen' => $id]),
            'pagination' => ['pageSize' => 10]
        ]);

        $peraturan = new ActiveDataProvider([
            'query' => PeraturanTerkait::find()->where(['id_dokumen' => $id]),
            'pagination' => ['pageSize' => 10]
        ]);

        $dokumen = new ActiveDataProvider([
            'query' => DokumenTerkait::find()->where(['id_dokumen' => $id]),
            'pagination' => ['pageSize' => 10]
        ]);

        $ujimateri = new ActiveDataProvider([
            'query' => HasilUjiMateri::find()->where(['id_dokumen' => $id]),
            'pagination' => ['pageSize' => 10]
        ]);


        $abstrak = Abstrak::find()->where(['id_dokumen' => $id])->one();

        $status = new ActiveDataProvider([
            'query' => DataStatus::find()->where(['id_dokumen' => $id]),
            'pagination' => ['pageSize' => 10]
        ]);

        $log = new ActiveDataProvider([
            'query' => LogPustakawan::find()->where(['dokumen_id' => $id]),
            'pagination' => ['pageSize' => 200]
        ]);

        return $this->render('view', [
            'model' => $this->findModel($id),
            'teu' => $teu,
            'subyek' => $subyek,
            'lampiran' => $lampiran,
            'peraturan' => $peraturan,
            'dokumen' => $dokumen,
            'status' => $status,
            'abstrak' => $abstrak,
            'ujimateri' => $ujimateri,
            'log' => $log,

        ]);
    }


    public function actionCreate2()
    {
        return $this->createPeraturan(true);
    }

    public function actionCreate()
    {
        return $this->createPeraturan(false);
    }

    private function createPeraturan(bool $withTeu)
    {
        $model = new Peraturan();
        $model->tipe_dokumen = DokumenJdih::TYPE_PERATURAN;
        $model->is_publish = 0;
        $lampiran = new DataLampiran();
        $teu = $withTeu ? new DataPengarang() : null;

        if ($model->load(Yii::$app->request->post())) {
            $this->restoreManagedDocumentFields($model);
            $model->tipe_dokumen = DokumenJdih::TYPE_PERATURAN;
            $model->is_publish = 0;
            $this->loadAttachmentMetadata($lampiran);
            if ($teu !== null) {
                $teu->load(Yii::$app->request->post());
            }
            $this->normalizeDocumentType($model);

            if ($this->saveDocument($model, $lampiran, $teu)) {
                Yii::$app->session->setFlash('success', 'Data Peraturan berhasil ditambahkan sebagai draft.');
                return $this->redirect(['view', 'id' => $model->id]);
            }
        }

        return $this->render($withTeu ? 'create' : 'create2', [
            'model' => $model,
            'lampiran' => $lampiran,
            'teu' => $teu,
        ]);
    }

    public function actionUpdate($id)
    {
        $model = $this->findModel($id);
        $lampiran = DataLampiran::find()->where(['id_dokumen' => $model->id])
            ->orderBy(['urutan' => SORT_ASC, 'id' => SORT_ASC])->one()
            ?: new DataLampiran(['id_dokumen' => $model->id]);

        if ($model->load(Yii::$app->request->post())) {
            $this->restoreManagedDocumentFields($model);
            $this->loadAttachmentMetadata($lampiran);
            $this->normalizeDocumentType($model);

            if ($this->saveDocument($model, $lampiran)) {
                Yii::$app->session->setFlash('success', 'Data Peraturan berhasil diubah.');
                return $this->redirect(['view', 'id' => $model->id]);
            }
        }

        return $this->render('update', ['model' => $model, 'lampiran' => $lampiran]);
    }

    public function actionUbahAbstrak($id)
    {
        $model = $this->findModel($id);
        if (Yii::$app->request->isPost) {
            // This form may replace the abstract, but must not update unrelated metadata.
            $lampiran = new DataLampiran(['id_dokumen' => $model->id]);
            if ($this->saveDocument($model, $lampiran, null, true)) {
                Yii::$app->session->setFlash('success', 'Dokumen abstrak berhasil diubah.');
                return $this->redirect(['view', 'id' => $model->id]);
            }
        }

        return $this->render('update-abstrak', ['model' => $model]);
    }

    /**
     * Saves metadata, uploaded files, related records and audit log as one operation.
     * Existing files remain available if validation or the database transaction fails.
     */
    private function saveDocument(
        Peraturan $model,
        DataLampiran $lampiran,
        ?DataPengarang $teu = null,
        bool $abstractOnly = false
    ): bool {
        $newFiles = [];
        $oldAbstract = $model->abstrak;
        $oldAttachment = $lampiran->dokumen_lampiran;
        $oldAttachmentUrl = $lampiran->url_lampiran;
        $wasNew = $model->isNewRecord;
        $oldId = $model->id;
        $transaction = Yii::$app->db->beginTransaction();
        $uploadTarget = $model;
        $uploadAttribute = 'abstrak';

        try {
            if ($model->hasErrors()) {
                throw new \DomainException('Validasi jenis peraturan gagal.');
            }
            $abstract = UploadedFile::getInstance($model, 'abstrak');
            $file = $abstractOnly ? null : UploadedFile::getInstance($lampiran, 'dokumen_lampiran');
            if ($abstractOnly && $abstract === null) {
                $model->addError('abstrak', 'Pilih file PDF untuk dokumen abstrak.');
                throw new \DomainException('PDF abstrak wajib diunggah.');
            }
            if ($abstract !== null) {
                $model->abstrak = $this->savePublicPdf($abstract);
                $newFiles[] = $model->abstrak;
            }
            if ($file !== null) {
                $uploadTarget = $lampiran;
                $uploadAttribute = 'dokumen_lampiran';
                $lampiran->dokumen_lampiran = $this->savePublicPdf($file);
                $newFiles[] = $lampiran->dokumen_lampiran;
                $lampiran->url_lampiran = null;
                if (trim((string) $lampiran->judul_lampiran) === '') {
                    $lampiran->judul_lampiran = $file->name;
                }
            }
            if (!$abstractOnly && $lampiran->isNewRecord && $file === null
                && trim((string) $lampiran->judul_lampiran) !== '') {
                $lampiran->addError('dokumen_lampiran', 'Pilih file PDF untuk lampiran.');
                throw new \DomainException('PDF wajib diunggah.');
            }

            if (!$model->save()) {
                throw new \DomainException('Validasi metadata gagal.');
            }
            if (!$abstractOnly && (!$lampiran->isNewRecord || $file !== null)) {
                $lampiran->id_dokumen = $model->id;
                if (!$lampiran->save()) {
                    throw new \DomainException('Validasi lampiran gagal.');
                }
            }
            if ($teu !== null) {
                $teu->id_dokumen = $model->id;
                if (!$teu->save()) {
                    throw new \DomainException('Validasi T.E.U gagal.');
                }
            }

            $this->writeAudit($model->id, $wasNew ? 'Tambah Peraturan' : 'Ubah Peraturan');
            $transaction->commit();
            return true;
        } catch (\InvalidArgumentException $e) {
            $uploadTarget->addError($uploadAttribute, $e->getMessage());
        } catch (\DomainException $e) {
            Yii::$app->session->setFlash('error', 'Data belum disimpan. Periksa pesan validasi pada form.');
        } catch (\Throwable $e) {
            Yii::error($e, __METHOD__);
            Yii::$app->session->setFlash('error', 'Data gagal disimpan. Silakan coba kembali atau hubungi administrator.');
        }

        if ($transaction->isActive) {
            $transaction->rollBack();
        }
        foreach ($newFiles as $filename) {
            DocumentStorage::deleteNew($filename);
        }
        $model->abstrak = $oldAbstract;
        $lampiran->dokumen_lampiran = $oldAttachment;
        $lampiran->url_lampiran = $oldAttachmentUrl;
        if ($wasNew) {
            $model->setOldAttributes(null);
            $model->id = $oldId;
        }
        return false;
    }

    private function restoreManagedDocumentFields(Peraturan $model): void
    {
        foreach ([
            'tipe_dokumen', 'is_publish', 'abstrak', 'gambar_sampul', '_created_by', '_updated_by',
            'created_at', 'updated_at', 'hit_see', 'hit_download',
        ] as $attribute) {
            $model->setAttribute($attribute, $model->getOldAttribute($attribute));
        }
    }

    private function loadAttachmentMetadata(DataLampiran $model): void
    {
        $oldAttributes = $model->getAttributes();
        $model->load(Yii::$app->request->post());
        foreach ([
            'id_dokumen', 'dokumen_lampiran', 'url_lampiran', '_created_by', '_updated_by',
            'created_at', 'updated_at',
        ] as $attribute) {
            $model->setAttribute($attribute, $oldAttributes[$attribute]);
        }
    }

    private function normalizeDocumentType(Peraturan $model): void
    {
        $value = $model->jenis_peraturan;
        if (!is_scalar($value)) {
            $model->addError('jenis_peraturan', 'Pilih jenis peraturan yang valid.');
            return;
        }
        $type = ctype_digit((string) $value)
            ? JenisPeraturan::findOne($value)
            : JenisPeraturan::find()->where(['name' => $value])->one();

        // Only a type within the Peraturan hierarchy may classify this document.
        if ($type === null || !$this->isPeraturanType($type)) {
            $model->addError('jenis_peraturan', 'Pilih jenis peraturan yang valid.');
            return;
        }
        $model->jenis_peraturan = $type->name;
        $model->singkatan_jenis = $type->singkatan;
        $model->dokumen_type_id = $type->id;
    }

    private function isPeraturanType(JenisPeraturan $type): bool
    {
        $visited = [];
        while ($type !== null && !isset($visited[$type->id])) {
            if ((int) $type->parent_id === DokumenJdih::TYPE_PERATURAN) {
                return true;
            }
            $visited[$type->id] = true;
            $type = JenisPeraturan::findOne($type->parent_id);
        }
        return false;
    }

    private function writeAudit($documentId, string $action): void
    {
        $log = new LogPustakawan([
            'dokumen_id' => $documentId,
            'controller' => 'Peraturan',
            'aksi' => $action,
            'keterangan' => 'User ' . Yii::$app->user->identity->username . ' melakukan ' . $action
                . ' pada ' . DateHelper::formatIndonesian(date('Y-m-d H:i:s')),
        ]);
        if (!$log->save()) {
            throw new \RuntimeException('Audit log tidak dapat disimpan.');
        }
    }

    public function actionHapusAbstrak($id)
    {
        $model = Abstrak::findOne($id);
        if ($model === null) {
            throw new NotFoundHttpException('Data abstrak tidak ditemukan.');
        }
        $this->findModel($model->id_dokumen);
        $documentId = $model->id_dokumen;
        $transaction = Yii::$app->db->beginTransaction();
        try {
            if ($model->delete() === false) {
                throw new \RuntimeException('Data abstrak gagal dihapus.');
            }
            $this->writeAudit($documentId, 'Hapus Abstrak');
            $transaction->commit();
            Yii::$app->session->setFlash('success', 'Data Abstrak berhasil dihapus.');
        } catch (\Throwable $e) {
            $transaction->rollBack();
            Yii::error($e, __METHOD__);
            Yii::$app->session->setFlash('error', 'Data Abstrak gagal dihapus.');
        }
        return $this->redirect(['view', 'id' => $documentId]);
    }

    public function actionDelete($id)
    {
        $model = $this->findModel($id);
        $transaction = Yii::$app->db->beginTransaction();
        try {
            if ($model->delete() === false) {
                throw new \RuntimeException('Data peraturan gagal dihapus.');
            }
            $this->writeAudit($id, 'Hapus Peraturan');
            $transaction->commit();
            Yii::$app->session->setFlash('success', 'Data Peraturan berhasil dihapus.');
        } catch (\yii\db\IntegrityException $e) {
            $transaction->rollBack();
            Yii::$app->session->setFlash('error', 'Data Peraturan tidak dapat dihapus karena dipakai modul lain.');
        } catch (\Throwable $e) {
            $transaction->rollBack();
            Yii::error($e, __METHOD__);
            Yii::$app->session->setFlash('error', 'Data Peraturan gagal dihapus.');
        }
        return $this->redirect(['index']);
    }

    protected function findModel($id)
    {
        if (($model = Peraturan::findOne(['id' => $id, 'tipe_dokumen' => DokumenJdih::TYPE_PERATURAN])) !== null) {
            return $model;
        } else {
            throw new NotFoundHttpException('The requested page does not exist.');
        }
    }

    protected function savePublicPdf(UploadedFile $file)
    {
        return DocumentStorage::store($file);
    }

    /*---------- BEGIN TEU -----------------*/

    public function actionTambahPengarang($id)
    {
        $model = new DataPengarang();
        if ($model->load(Yii::$app->request->post())) {
            $model->id_dokumen = $id;
            if ($model->save()) {

                $log = new LogPustakawan();
                $log->dokumen_id = $id;
                $log->controller = 'Peraturan';
                $log->aksi = 'Tambah Pengarang';
                $log->keterangan = 'User ' . \Yii::$app->user->identity->username . ' melakukan tambah data pengarang pada ' . DateHelper::formatIndonesian(date('Y-m-d H:i:s'));
                $log->save();

                Yii::$app->session->setFlash('success', 'Data Pengarang berhasil ditambah');
                return $this->redirect(['view', 'id' => $id]);
            }
        } else {
            return $this->render('teu/create-teu', [
                'model' => $model,
                'id' => $id,
            ]);
        }
    }

    public function actionTambahPengarang2($id)
    {
        $model = new Pengarang();
        $teu = new DataPengarang();
        if ($model->load(Yii::$app->request->post()) && $teu->load(Yii::$app->request->post())) {
            $model->status = 'Publish';
            if ($model->save()) {

                $teu->id_dokumen = $id;
                $teu->nama_pengarang = $model->id;
                $teu->save();

                $log = new LogPustakawan();
                $log->dokumen_id = $id;
                $log->controller = 'Peraturan';
                $log->aksi = 'Tambah Pengarang';
                $log->keterangan = 'User ' . \Yii::$app->user->identity->username . ' melakukan tambah data pengarang pada ' . DateHelper::formatIndonesian(date('Y-m-d H:i:s'));
                $log->save();

                Yii::$app->session->setFlash('success', 'Data Pengarang berhasil ditambah');
                return $this->redirect(['view', 'id' => $id]);
            }
        } else {
            return $this->render('teu/create-teu2', [
                'model' => $model,
                'teu' => $teu,
                'id' => $id,
            ]);
        }
    }

    public function actionUbahPengarang($id)
    {
        $model = DataPengarang::findOne($id);
        if ($model->load(Yii::$app->request->post())) {
            if ($model->save()) {

                $log = new LogPustakawan();
                $log->dokumen_id = $model->id_dokumen;
                $log->controller = 'Peraturan';
                $log->aksi = 'Ubah Pengarang';
                $log->keterangan = 'User ' . \Yii::$app->user->identity->username . ' melakukan ubah data pengarang pada ' . DateHelper::formatIndonesian(date('Y-m-d H:i:s'));
                $log->save();
                Yii::$app->session->setFlash('warning', 'Data Pengarang berhasil diubah');
                return $this->redirect(['view', 'id' => $model->id_dokumen]);
            }
        } else {
            return $this->render('teu/update-teu', [
                'model' => $model,
            ]);
        }
    }

    public function actionHapusPengarang($id)
    {
        $model = DataPengarang::findOne($id);
        $model->delete();
        $log = new LogPustakawan();
        $log->dokumen_id = $model->id_dokumen;
        $log->controller = 'Peraturan';
        $log->aksi = 'Hapus Pengarang';
        $log->keterangan = 'User ' . \Yii::$app->user->identity->username . ' melakukan hapus data pengarang peraturan pada ' . DateHelper::formatIndonesian(date('Y-m-d H:i:s'));
        $log->save();
        Yii::$app->session->setFlash('danger', 'Data Pengarang berhasil dihapus');
        return $this->redirect(['view', 'id' => $model->id_dokumen]);
    }


    /*---------- END TEU -----------------*/

    /*---------- BEGIN SUBYEK -----------------*/

    public function actionTambahSubyek($id)
    {
        $peraturan = Peraturan::findOne($id);
        $model = new DataSubyek();
        if ($model->load(Yii::$app->request->post())) {
            $model->id_dokumen = $id;
            if ($model->save()) {

                $log = new LogPustakawan();
                $log->dokumen_id = $id;
                $log->controller = 'Peraturan';
                $log->aksi = 'Tambah Subjek';
                $log->keterangan = 'User ' . \Yii::$app->user->identity->username . ' melakukan tambah data subjek peraturan ' . Html::a($peraturan->judul, ['/peraturan/view', 'id' => $id], ['target' => '_blank']) . ' pada ' . DateHelper::formatIndonesian(date('Y-m-d H:i:s'));
                $log->save();

                Yii::$app->session->setFlash('success', 'Data Subyek berhasil ditambah');
                return $this->redirect(['view', 'id' => $id]);
            }
        } else {
            return $this->render('subyek/create-subyek', [
                'model' => $model,
            ]);
        }
    }

    public function actionUbahSubyek($id)
    {
        $model = DataSubyek::findOne($id);
        if ($model->load(Yii::$app->request->post())) {
            if ($model->save()) {

                $log = new LogPustakawan();
                $log->dokumen_id = $model->id_dokumen;
                $log->controller = 'Peraturan';
                $log->aksi = 'Ubah Subjek';
                $log->keterangan = 'User ' . \Yii::$app->user->identity->username . ' melakukan ubah data subjek peraturan pada ' . DateHelper::formatIndonesian(date('Y-m-d H:i:s'));
                $log->save();
                Yii::$app->session->setFlash('warning', 'Data Subyek berhasil diubah');
                return $this->redirect(['view', 'id' => $model->id_dokumen]);
            }
        } else {
            return $this->render('subyek/update-subyek', [
                'model' => $model,
            ]);
        }
    }

    public function actionHapusSubyek($id)
    {
        $model = DataSubyek::findOne($id);
        $model->delete();
        $log = new LogPustakawan();
        $log->dokumen_id = $model->id_dokumen;
        $log->controller = 'Peraturan';
        $log->aksi = 'Hapus Subjek';
        $log->keterangan = 'User ' . \Yii::$app->user->identity->username . ' melakukan hapus data subjek peraturan pada ' . DateHelper::formatIndonesian(date('Y-m-d H:i:s'));
        $log->save();
        Yii::$app->session->setFlash('danger', 'Data Subyek berhasil dihapus');
        return $this->redirect(['view', 'id' => $model->id_dokumen]);
    }


    /*---------- END SUBYEK -----------------*/


    /*---------- BEGIN LAMPIRAN -----------------*/

    public function actionTambahLampiran($id)
    {
        $document = $this->findModel($id);
        $model = new DataLampiran(['id_dokumen' => $document->id]);
        if (Yii::$app->request->isPost) {
            $this->loadAttachmentMetadata($model);
            if ($this->saveAttachment($model, true)) {
                Yii::$app->session->setFlash('success', 'Data Lampiran berhasil ditambah.');
                return $this->redirect(['view', 'id' => $document->id]);
            }
        }

        return $this->render('lampiran/create-lampiran', ['model' => $model]);
    }

    public function actionUbahLampiran($id)
    {
        $model = $this->findAttachment($id);
        if (Yii::$app->request->isPost) {
            $this->loadAttachmentMetadata($model);
            if ($this->saveAttachment($model, false)) {
                Yii::$app->session->setFlash('success', 'Data Lampiran berhasil diubah.');
                return $this->redirect(['view', 'id' => $model->id_dokumen]);
            }
        }

        return $this->render('lampiran/update-lampiran', ['model' => $model]);
    }

    private function saveAttachment(DataLampiran $model, bool $requireUpload): bool
    {
        $oldFilename = $model->dokumen_lampiran;
        $oldUrl = $model->url_lampiran;
        $newFilename = null;
        $transaction = Yii::$app->db->beginTransaction();

        try {
            $file = UploadedFile::getInstance($model, 'dokumen_lampiran');
            if ($file !== null) {
                $newFilename = $this->savePublicPdf($file);
                $model->dokumen_lampiran = $newFilename;
                $model->url_lampiran = null;
                if (trim((string) $model->judul_lampiran) === '') {
                    $model->judul_lampiran = $file->name;
                }
            } elseif ($requireUpload || empty($model->dokumen_lampiran)) {
                $model->addError('dokumen_lampiran', 'Pilih file PDF untuk lampiran.');
                throw new \DomainException('PDF wajib diunggah.');
            }
            if (!$model->save()) {
                throw new \DomainException('Validasi lampiran gagal.');
            }
            $this->writeAudit($model->id_dokumen, $requireUpload ? 'Tambah Lampiran' : 'Ubah Lampiran');
            $transaction->commit();
            return true;
        } catch (\InvalidArgumentException $e) {
            $model->addError('dokumen_lampiran', $e->getMessage());
        } catch (\DomainException $e) {
            Yii::$app->session->setFlash('error', 'Lampiran belum disimpan. Periksa pesan validasi pada form.');
        } catch (\Throwable $e) {
            Yii::error($e, __METHOD__);
            Yii::$app->session->setFlash('error', 'Lampiran gagal disimpan. Silakan coba kembali atau hubungi administrator.');
        }

        if ($transaction->isActive) {
            $transaction->rollBack();
        }
        if ($newFilename !== null) {
            DocumentStorage::deleteNew($newFilename);
        }
        $model->dokumen_lampiran = $oldFilename;
        $model->url_lampiran = $oldUrl;
        return false;
    }

    private function findAttachment($id): DataLampiran
    {
        $model = DataLampiran::findOne($id);
        if ($model === null) {
            throw new NotFoundHttpException('Data lampiran tidak ditemukan.');
        }
        $this->findModel($model->id_dokumen);
        return $model;
    }

    public function actionHapusLampiran($id)
    {
        $model = $this->findAttachment($id);
        $documentId = $model->id_dokumen;
        $transaction = Yii::$app->db->beginTransaction();
        try {
            if ($model->delete() === false) {
                throw new \RuntimeException('Data lampiran gagal dihapus.');
            }
            $this->writeAudit($documentId, 'Hapus Lampiran');
            $transaction->commit();
            Yii::$app->session->setFlash('success', 'Data Lampiran berhasil dihapus.');
        } catch (\Throwable $e) {
            $transaction->rollBack();
            Yii::error($e, __METHOD__);
            Yii::$app->session->setFlash('error', 'Data Lampiran gagal dihapus.');
        }
        // Retain the physical file: legacy records may share the same filename.
        return $this->redirect(['view', 'id' => $documentId]);
    }
    /*---------- END LAMPIRAN -----------------*/

    /*---------- BEGIN PERATURAN TERKAIT -----------------*/

    public function actionTambahPeraturanTerkait($id)
    {
        $model = new PeraturanTerkait();
        if ($model->load(Yii::$app->request->post())) {
            $model->id_dokumen = $id;
            if ($model->save()) {

                $log = new LogPustakawan();
                $log->dokumen_id = $model->id_dokumen;
                $log->controller = 'Peraturan';
                $log->aksi = 'Tambah Peraturan Terkait';
                $log->keterangan = 'User ' . \Yii::$app->user->identity->username . ' melakukan tambah data peraturan terkait pada ' . DateHelper::formatIndonesian(date('Y-m-d H:i:s'));
                $log->save();
                Yii::$app->session->setFlash('success', 'Data Peraturan Terkait berhasil ditambah');
                return $this->redirect(['view', 'id' => $id]);
            }
        } else {
            return $this->render('peraturan-terkait/create-peraturan-terkait', [
                'model' => $model,
            ]);
        }
    }

    public function actionUbahPeraturanTerkait($id)
    {
        $model = PeraturanTerkait::findOne($id);
        if ($model->load(Yii::$app->request->post())) {
            if ($model->save()) {
                $log = new LogPustakawan();
                $log->dokumen_id = $model->id_dokumen;
                $log->controller = 'Peraturan';
                $log->aksi = 'Ubah Peraturan Terkait';
                $log->keterangan = 'User ' . \Yii::$app->user->identity->username . ' melakukan ubah data peraturan terkait pada ' . DateHelper::formatIndonesian(date('Y-m-d H:i:s'));
                $log->save();
                Yii::$app->session->setFlash('warning', 'Data Peraturan Terkait berhasil diubah');
                return $this->redirect(['view', 'id' => $model->id_dokumen]);
            }
        } else {
            return $this->render('peraturan-terkait/update-peraturan-terkait', [
                'model' => $model,
            ]);
        }
    }

    public function actionHapusPeraturanTerkait($id)
    {
        $model = PeraturanTerkait::findOne($id);
        $model->delete();
        $log = new LogPustakawan();
        $log->dokumen_id = $model->id_dokumen;
        $log->controller = 'Peraturan';
        $log->aksi = 'Hapus Peraturan Terkait';
        $log->keterangan = 'User ' . \Yii::$app->user->identity->username . ' melakukan hapus data peraturan terkait pada ' . DateHelper::formatIndonesian(date('Y-m-d H:i:s'));
        $log->save();
        Yii::$app->session->setFlash('danger', 'Data Peraturan Terkait berhasil dihapus');
        return $this->redirect(['view', 'id' => $model->id_dokumen]);
    }


    /*---------- END PERATURAN TERKAIT -----------------*/

    /*---------- BEGIN DOKUMEN TERKAIT -----------------*/

    public function actionTambahDokumenTerkait($id)
    {
        $model = new DokumenTerkait();
        if ($model->load(Yii::$app->request->post())) {
            $model->id_dokumen = $id;
            $dokumen = DataLampiran::findOne($model->urutan);
            if (!empty($dokumen)) {
                $model->document_terkait = $dokumen->dokumen_lampiran;
            }

            if ($model->save()) {
                $log = new LogPustakawan();
                $log->dokumen_id = $model->id_dokumen;
                $log->controller = 'Peraturan';
                $log->aksi = 'Tambah Dokumen Terkait';
                $log->keterangan = 'User ' . \Yii::$app->user->identity->username . ' melakukan tambah data dokumen terkait peraturan pada ' . DateHelper::formatIndonesian(date('Y-m-d H:i:s'));
                $log->save();
                Yii::$app->session->setFlash('success', 'Data Dokumen terkait berhasil ditambah');
                return $this->redirect(['view', 'id' => $id]);
            }
        } else {
            return $this->render('dokumen/create-dokumen', [
                'model' => $model,
            ]);
        }
    }

    public function actionTambahDokumenTerkaitList($id)
    {
        $model = new DokumenTerkait();
        if ($model->load(Yii::$app->request->post())) {
            $model->id_dokumen = $id;

            $dokumen = DataLampiran::find()->where(['id_dokumen' => $model->id_dokumen_terkait])->one();
            if (!empty($dokumen)) {
                $model->document_terkait = $dokumen->dokumen_lampiran;
                $model->id_dokumen_terkait = $dokumen->id_dokumen;
            }
            if ($model->save()) {
                $log = new LogPustakawan();
                $log->dokumen_id = $id;
                $log->controller = 'Peraturan';
                $log->aksi = 'Tambah Dokumen Terkait';
                $log->keterangan = 'User ' . \Yii::$app->user->identity->username . ' melakukan tambah data dokumen terkait pada ' . DateHelper::formatIndonesian(date('Y-m-d H:i:s'));
                $log->save();
                Yii::$app->session->setFlash('success', 'Data Dokumen terkait berhasil ditambah');
                return $this->redirect(['view', 'id' => $id]);
            }
        } else {
            return $this->render('dokumen/create-dokumen-list', [
                'model' => $model,
            ]);
        }
    }

    public function actionUbahDokumenTerkait($id)
    {
        $model = DokumenTerkait::findOne($id);
        $old = $model->document_terkait;
        if ($model->load(Yii::$app->request->post())) {

            $document_terkait = UploadedFile::getInstance($model, 'document_terkait');

            if (!empty($document_terkait)) {
                $model->document_terkait = FileHelper::sanitizeFilename($document_terkait->name);
                $path = Yii::getAlias('@common') . '/dokumen/' . $model->document_terkait;
                $document_terkait->saveAs($path);
            } else {
                $model->document_terkait = $old;
            }
            if ($model->save(false)) {

                $log = new LogPustakawan();
                $log->dokumen_id = $model->id_dokumen;
                $log->controller = 'Peraturan';
                $log->aksi = 'Ubah Dokumen Terkait';
                $log->keterangan = 'User ' . \Yii::$app->user->identity->username . ' melakukan ubah data dokumen terkait peraturan pada ' . DateHelper::formatIndonesian(date('Y-m-d H:i:s'));
                $log->save();
                Yii::$app->session->setFlash('warning', 'Data Dokumen terkait berhasil diubah');
                return $this->redirect(['view', 'id' => $model->id_dokumen]);
            }
        } else {
            return $this->render('dokumen/update-dokumen', [
                'model' => $model,
            ]);
        }
    }

    public function actionHapusDokumenTerkait($id)
    {
        $model = DokumenTerkait::findOne($id);
        $model->delete();
        $log = new LogPustakawan();
        $log->dokumen_id = $model->id_dokumen;
        $log->controller = 'Peraturan';
        $log->aksi = 'Hapus Dokumen Terkait';
        $log->keterangan = 'User ' . \Yii::$app->user->identity->username . ' melakukan hapus data dokumen terkait peraturan pada ' . DateHelper::formatIndonesian(date('Y-m-d H:i:s'));
        $log->save();
        Yii::$app->session->setFlash('danger', 'Data Dokumen terkait berhasil dihapus');
        return $this->redirect(['view', 'id' => $model->id_dokumen]);
    }
    /*---------- END DOKUMEN -----------------*/


    /*---------- BEGIN UJI MATERI -----------------*/

    public function actionTambahHasilUjiMateri($id)
    {
        $model = new HasilUjiMateri();
        if ($model->load(Yii::$app->request->post())) {
            $model->id_dokumen = $id;
            $hasil_uji_materi = UploadedFile::getInstance($model, 'hasil_uji_materi');

            if (!empty($hasil_uji_materi)) {
                $model->hasil_uji_materi = FileHelper::sanitizeFilename($hasil_uji_materi->name);
                $path = Yii::getAlias('@common') . '/dokumen/' . $model->hasil_uji_materi;
                $hasil_uji_materi->saveAs($path);
            }

            if ($model->save()) {
                $log = new LogPustakawan();
                $log->dokumen_id = $model->id_dokumen;
                $log->controller = 'Peraturan';
                $log->aksi = 'Tambah Uji Materi';
                $log->keterangan = 'User ' . \Yii::$app->user->identity->username . ' melakukan tambah data uji materi pada ' . DateHelper::formatIndonesian(date('Y-m-d H:i:s'));
                $log->save();
                Yii::$app->session->setFlash('success', 'Data Hasil Uji Materi berhasil ditambah');
                return $this->redirect(['view', 'id' => $id]);
            }
        } else {
            return $this->render('hasil-uji-materi/create-hasil-uji-materi', [
                'model' => $model,
            ]);
        }
    }

    public function actionUbahHasilUjiMateri($id)
    {
        $model = HasilUjiMateri::findOne($id);
        $old = $model->hasil_uji_materi;
        if ($model->load(Yii::$app->request->post())) {

            $hasil_uji_materi = UploadedFile::getInstance($model, 'hasil_uji_materi');

            if (!empty($hasil_uji_materi)) {
                $model->hasil_uji_materi = FileHelper::sanitizeFilename($hasil_uji_materi->name);
                $path = Yii::getAlias('@common') . '/dokumen/' . $model->hasil_uji_materi;
                $hasil_uji_materi->saveAs($path);
            } else {
                $model->hasil_uji_materi = $old;
            }
            if ($model->save()) {
                $log = new LogPustakawan();
                $log->dokumen_id = $model->id_dokumen;
                $log->controller = 'Peraturan';
                $log->aksi = 'Ubah Uji Materi';
                $log->keterangan = 'User ' . \Yii::$app->user->identity->username . ' melakukan ubah data uji materi peraturan pada ' . DateHelper::formatIndonesian(date('Y-m-d H:i:s'));
                $log->save();
                Yii::$app->session->setFlash('warning', 'Data Hasil Uji Materi berhasil diubah');
                return $this->redirect(['view', 'id' => $model->id_dokumen]);
            }
        } else {
            return $this->render('hasil-uji-materi/update-hasil-uji-materi', [
                'model' => $model,
            ]);
        }
    }

    public function actionHapusHasilUjiMateri($id)
    {
        $model = HasilUjiMateri::findOne($id);
        $model->delete();
        $log = new LogPustakawan();
        $log->dokumen_id = $model->id_dokumen;
        $log->controller = 'Peraturan';
        $log->aksi = 'Hapus Uji Materi';
        $log->keterangan = 'User ' . \Yii::$app->user->identity->username . ' melakukan hapus data uji materi pada ' . DateHelper::formatIndonesian(date('Y-m-d H:i:s'));
        $log->save();
        Yii::$app->session->setFlash('danger', 'Data Hasil Uji Materi berhasil dihapus');
        return $this->redirect(['view', 'id' => $model->id_dokumen]);
    }
    /*---------- END HASIL UJI MATERI -----------------*/

    /*---------- BEGIN DATA STATUS -----------------*/

    public function actionTambahStatus($id)
    {
        $model = new DataStatus();
        if ($model->load(Yii::$app->request->post())) {
            $model->id_dokumen = $id;
            if ($model->save()) {

                switch ($model->status_peraturan) {
                    case 'dicabut':
                        $model2 = new DataStatus();
                        $model2->id_dokumen = Yii::$app->request->post('DataStatus')['id_dokumen_target'];
                        $model2->status_peraturan = 'mencabut';
                        $model2->id_dokumen_target = $id;
                        $model2->tanggal_perubahan = Yii::$app->request->post('DataStatus')['tanggal_perubahan'];
                        $model2->save(false);

                        $model3 = Peraturan::findOne($id);

                        if (!empty($model3)) {
                            $model3->status = 'Tidak Berlaku';
                            $model3->status_terakhir = 'dicabut';
                            $model3->save(false);
                        }

                        $model4 = Peraturan::findOne($model2->id_dokumen);

                        if (!empty($model4)) {
                            $model4->status = 'Berlaku';
                            $model4->status_terakhir = 'mencabut';
                            $model4->save(false);
                        }
                        break;

                    case 'mencabut':

                        $peraturan = Peraturan::findOne($model->id_dokumen_target);
                        if (!empty($peraturan)) {
                            if ($peraturan->status_terakhir == 'Tidak Berlaku') {
                                Yii::$app->session->setFlash('danger', 'peraturan sudah tidak berlaku');
                                return $this->redirect(['view', 'id' => $id]);
                            } else {
                                $model2 = new DataStatus();
                                $model2->id_dokumen = Yii::$app->request->post('DataStatus')['id_dokumen_target'];
                                $model2->status_peraturan = 'dicabut';
                                $model2->id_dokumen_target = $id;
                                $model2->tanggal_perubahan = Yii::$app->request->post('DataStatus')['tanggal_perubahan'];
                                $model2->save(false);

                                $model3 = Peraturan::findOne($id);
                                if (!empty($model3)) {
                                    $model3->status = 'Berlaku';
                                    $model3->status_terakhir = 'mencabut';
                                    $model3->save(false);
                                }

                                $model4 = Peraturan::findOne($model2->id_dokumen);

                                if (!empty($model4)) {
                                    $model4->status = 'Tidak Berlaku';
                                    $model4->status_terakhir = 'dicabut';
                                    $model4->save(false);
                                }
                            }
                        }
                        break;

                    case 'mengubah':
                        $model2 = new DataStatus();
                        $peraturan = Peraturan::findOne($model->id_dokumen_target);
                        if (!empty($peraturan)) {
                            if ($peraturan->status == 'Tidak Berlaku') {
                                Yii::$app->session->setFlash('danger', 'peraturan sudah tidak berlaku');
                                return $this->redirect(['view', 'id' => $id]);
                            } else {
                                $model2->id_dokumen = Yii::$app->request->post('DataStatus')['id_dokumen_target'];
                                $model2->status_peraturan = 'diubah';
                                $model2->id_dokumen_target = $id;
                                $model2->tanggal_perubahan = Yii::$app->request->post('DataStatus')['tanggal_perubahan'];
                                $model2->save(false);

                                $model3 = Peraturan::findOne($id);
                                $model3->status = 'Berlaku';
                                $model3->status_terakhir = 'Mengubah';
                                $model3->save(false);

                                $model4 = Peraturan::findOne($model2->id_dokumen);

                                if (!empty($model4)) {
                                    $model4->status = 'Berlaku';
                                    $model4->status_terakhir = 'Diubah';
                                    $model4->save(false);
                                }
                            }
                        }
                        break;

                    case 'diubah':
                        $model2 = new DataStatus();
                        $model2->id_dokumen = Yii::$app->request->post('DataStatus')['id_dokumen_target'];
                        $model2->status_peraturan = 'mengubah';
                        $model2->id_dokumen_target = $id;
                        $model2->tanggal_perubahan = Yii::$app->request->post('DataStatus')['tanggal_perubahan'];
                        $model2->save(false);

                        $model3 = Peraturan::findOne($id);
                        if (!empty($model3)) {
                            $model3->status = 'Berlaku';
                            $model3->status_terakhir = 'diubah';
                            $model3->save(false);
                        }

                        $model4 = Peraturan::findOne($model2->id_dokumen);

                        if (!empty($model4)) {
                            $model4->status = 'Berlaku';
                            $model4->status_terakhir = 'mengubah';
                            $model4->save(false);
                        }
                        break;

                    case '-':
                        $model2 = new DataStatus();
                        $model2->id_dokumen = 0;
                        $model2->status_peraturan = '-';
                        $model2->id_dokumen_target = $id;
                        $model2->tanggal_perubahan = Yii::$app->request->post('DataStatus')['tanggal_perubahan'];
                        $model2->save(false);

                        $model3 = Peraturan::findOne($id);
                        if (!empty($model3)) {
                            $model3->status = '-';
                            $model3->status_terakhir = '-';
                            $model3->save(false);
                        }

                        $model4 = Peraturan::findOne($model2->id_dokumen);

                        if (!empty($model4)) {
                            $model4->status = '-';
                            $model4->status_terakhir = '-';
                            $model4->save(false);
                        }
                        break;
                }

                $log = new LogPustakawan();
                $log->dokumen_id = $model->id_dokumen;
                $log->controller = 'Peraturan';
                $log->aksi = 'Tambah Status';
                $log->keterangan = 'User ' . \Yii::$app->user->identity->username . ' melakukan tambah data status peraturan pada ' . DateHelper::formatIndonesian(date('Y-m-d H:i:s'));
                $log->save();
                Yii::$app->session->setFlash('success', 'Data Status berhasil ditambah');
                return $this->redirect(['view', 'id' => $id]);
            }
        } else {
            Yii::$app->session->setFlash('danger', 'harap diperhatikan, Perubahan status berefek pada peraturan yang dituju dan status dari peraturan');
            return $this->render('status/create-status', [
                'model' => $model,
            ]);
        }
    }

    public function actionUbahStatus($id)
    {
        $model = DataStatus::findOne($id);
        if ($model->load(Yii::$app->request->post())) {
            if ($model->save()) {
                $log = new LogPustakawan();
                $log->dokumen_id = $model->id_dokumen;
                $log->controller = 'Peraturan';
                $log->aksi = 'Ubah Status';
                $log->keterangan = 'User ' . \Yii::$app->user->identity->username . ' melakukan ubah data status peraturan pada ' . DateHelper::formatIndonesian(date('Y-m-d H:i:s'));
                $log->save();
                Yii::$app->session->setFlash('warning', 'Data status berhasil diubah');
                return $this->redirect(['view', 'id' => $model->id_dokumen]);
            }
        } else {
            return $this->render('status/update-status', [
                'model' => $model,
            ]);
        }
    }

    public function actionHapusStatus($id)
    {
        $model = DataStatus::findOne($id);
        $model->delete();

        switch ($model->status_peraturan) {
            case 'dicabut':
                $model3 = Peraturan::findOne($model->id_dokumen);
                if (!empty($model3)) {
                    $model3->status = 'Berlaku';
                    $model3->status_terakhir = '';
                    $model3->save(false);
                }

                $model4 = Peraturan::findOne($model->id_dokumen_target);

                if (!empty($model4)) {
                    $model4->status = 'Berlaku';
                    $model4->status_terakhir = '';
                    $model4->save(false);
                }
                break;

            case 'mencabut':
                $model3 = Peraturan::findOne($model->id_dokumen);
                if (!empty($model3)) {
                    $model3->status = 'Berlaku';
                    $model3->status_terakhir = '';
                    $model3->save(false);
                }

                $model4 = Peraturan::findOne($model->id_dokumen_target);

                if (!empty($model4)) {
                    $model4->status = 'Berlaku';
                    $model4->status_terakhir = '';
                    $model4->save(false);
                }
                break;

            case 'mengubah':
                $model3 = Peraturan::findOne($model->id_dokumen);
                if (!empty($model3)) {
                    $model3->status = 'Berlaku';
                    $model3->status_terakhir = 'Berlaku';
                    $model3->save(false);
                }

                $model4 = Peraturan::findOne($model->id_dokumen_target);

                if (!empty($model4)) {
                    $model4->status = 'Berlaku';
                    $model4->status_terakhir = 'Berlaku';
                    $model4->save(false);
                }
                break;

            case 'diubah':
                $model3 = Peraturan::findOne($model->id_dokumen);
                if (!empty($model3)) {
                    $model3->status = 'Berlaku';
                    $model3->status_terakhir = 'Berlaku';
                    $model3->save(false);
                }

                $model4 = Peraturan::findOne($model->id_dokumen_target);

                if (!empty($model4)) {
                    $model4->status = 'Berlaku';
                    $model4->status_terakhir = 'Berlaku';
                    $model4->save(false);
                }
                break;
        }


        $log = new LogPustakawan();
        $log->dokumen_id = $model->id_dokumen;
        $log->controller = 'Peraturan';
        $log->aksi = 'Hapus Status';
        $log->keterangan = 'User ' . \Yii::$app->user->identity->username . ' melakukan hapus data status peraturan pada ' . DateHelper::formatIndonesian(date('Y-m-d H:i:s'));
        $log->save();
        Yii::$app->session->setFlash('danger', 'Data status berhasil dihapus');
        return $this->redirect(['view', 'id' => $model->id_dokumen]);
    }


    /*---------- END STATUS -----------------*/

    public function actionDownload($id, $file = null, $attachment = null)
    {
        $document = $this->findModel($id);
        if ($attachment !== null) {
            $model = DataLampiran::findOne(['id' => $attachment, 'id_dokumen' => $document->id]);
            if ($model === null || empty($model->dokumen_lampiran)) {
                throw new NotFoundHttpException('Data lampiran tidak ditemukan.');
            }
            return SafeDownload::sendDocument($model->dokumen_lampiran);
        }
        if ($file === null) {
            return $this->actionDownloadPeraturan($document->id);
        }
        $belongs = DataLampiran::find()
            ->where(['id_dokumen' => $document->id, 'dokumen_lampiran' => $file])->exists()
            || HasilUjiMateri::find()
                ->where(['id_dokumen' => $document->id, 'hasil_uji_materi' => $file])->exists()
            || DokumenTerkait::find()
                ->where(['id_dokumen' => $document->id, 'document_terkait' => $file])->exists();
        if (!$belongs) {
            throw new NotFoundHttpException('File tidak terkait dengan dokumen ini.');
        }
        return SafeDownload::sendDocument($file);
    }

    public function actionDownloadPeraturan($id)
    {
        $document = $this->findModel($id);
        $lampiran = DataLampiran::find()
            ->where(['id_dokumen' => $document->id])
            ->andWhere(['not', ['dokumen_lampiran' => null]])
            ->andWhere(['<>', 'dokumen_lampiran', ''])
            ->orderBy(['urutan' => SORT_ASC, 'id' => SORT_ASC])->one();
        if ($lampiran === null) {
            throw new NotFoundHttpException('Dokumen PDF tidak ditemukan.');
        }
        return SafeDownload::sendDocument($lampiran->dokumen_lampiran);
    }

    public function actionDownloadAbstrak($id)
    {
        $document = $this->findModel($id);
        if (empty($document->abstrak)) {
            throw new NotFoundHttpException('Dokumen abstrak tidak ditemukan.');
        }
        return SafeDownload::sendDocument($document->abstrak);
    }

    public function actionLoaddokumen($q = null, $id = null)
    {
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $out = ['results' => ['id' => '', 'text' => '']];
        if (!is_null($q)) {
            $query = new \yii\db\Query();
            $query->select('dokumen_lampiran AS id, dokumen_lampiran AS text')
                ->from('data_lampiran')
                ->where(['like', 'dokumen_lampiran', $q])
                ->limit(20);
            $command = $query->createCommand();
            $data = $command->queryAll();
            $out['results'] = array_values($data);
        } elseif ($id > 0) {
            $out['results'] = ['id' => $id, 'text' => $text];
        }
        return $out;
    }

    public function actionJenis($id)
    {
        Yii::$app->response->format = \yii\web\Response::FORMAT_RAW;
        $dokumen = JenisPeraturan::find()->where(['id' => $id])->one();
        $rows = JenisPeraturan::find()->where(['parent_id' => $id])->all();
        if (count($rows) > 0) {
            foreach ($rows as $branch) {
                echo '<option value="' . Html::encode($branch->name) . '">' . Html::encode($branch->singkatan) . '</option>';
            }
        } elseif ($dokumen !== null) {
            echo '<option value="' . Html::encode($dokumen->name) . '">' . Html::encode($dokumen->singkatan) . '</option>';
        }
    }


    public function actionJenis2($id)
    {
        Yii::$app->response->format = \yii\web\Response::FORMAT_RAW;
        $dokumen = JenisPeraturan::find()->where(['name' => $id])->one();
        if ($dokumen === null) {
            return;
        }
        $rows = JenisPeraturan::find()->where(['parent_id' => $dokumen->id])->all();
        if (count($rows) > 0) {
            foreach ($rows as $branch) {
                echo '<option value="' . Html::encode($branch->name) . '">' . Html::encode($branch->singkatan) . '</option>';
            }
        } else {
            echo '<option value="' . Html::encode($dokumen->name) . '">' . Html::encode($dokumen->singkatan) . '</option>';
        }
    }

    public function actionGetPeraturan($zipId)
    {
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $location = JenisPeraturan::find()->where(['name' => $zipId])->one();
        return $location;
    }


    public function actionLoadperaturan($q = null, $id = null)
    {
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $out = ['results' => ['id' => '', 'text' => '']];
        if (!is_null($q)) {
            $query = new \yii\db\Query();
            $query->select('id, judul AS text')
                ->from('document')
                ->where(['like', 'judul', $q])
                ->limit(20);
            $command = $query->createCommand();
            $data = $command->queryAll();
            $out['results'] = array_values($data);
        } elseif ($id > 0) {
            $out['results'] = ['id' => $id, 'text' => Peraturan::find($id)->judul];
        }
        return $out;
    }

    public function actionDokumenonly($q = null, $id = null)
    {
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $out = ['results' => ['id' => '', 'text' => '']];
        if (!is_null($q)) {
            $query = new \yii\db\Query();
            $query->select('id, judul AS text')
                ->from('document')
                ->where(['like', 'judul', $q])
                ->andWhere(['tipe_dokumen' => [DokumenJdih::TYPE_MONOGRAFI, DokumenJdih::TYPE_ARTIKEL, DokumenJdih::TYPE_PUTUSAN]])
                ->limit(20);
            $command = $query->createCommand();
            $data = $command->queryAll();
            $out['results'] = array_values($data);
        } elseif ($id > 0) {
            $out['results'] = ['id' => $id, 'text' => Peraturan::find($id)->judul];
        }
        return $out;
    }


    public function actionLoadteu($q = null, $id = null)
    {
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $out = ['results' => ['id' => '', 'text' => '']];
        if (!is_null($q)) {
            $query = new \yii\db\Query();
            $query->select('id, name AS text')
                ->from('pengarang')
                ->where(['like', 'name', $q])
                ->limit(20);
            $command = $query->createCommand();
            $data = $command->queryAll();
            $out['results'] = array_values($data);
        } elseif ($id > 0) {
            $out['results'] = ['id' => $id, 'text' => Peraturan::find($id)->judul];
        }
        return $out;
    }

    public function actionTambahAbstrak($id)
    {
        $model = new Abstrak();
        $peraturan = Peraturan::findOne($id);
        $datasubyek = DataSubyek::find()->where(['id_dokumen' => $id])->all();
        $simpan = '';
        if (!empty($datasubyek)) {
            foreach ($datasubyek as $data) {
                $simpan = $simpan . $data->subyek . '-';
            }
        }

        if ($model->load(Yii::$app->request->post())) {
            $model->subjek =  $simpan;
            $model->tahun = $peraturan->tahun_terbit;
            $model->id_dokumen = $id;
            if ($model->save()) {
                return $this->redirect(['view', 'id' => $id]);
            }
        } else {
            return $this->render('abstrak/create-tambah-abstrak', [
                'model' => $model,
                'peraturan' => $peraturan,
                'simpan' => $simpan,
                'id' => $id,
            ]);
        }
    }

    public function actionEditAbstrak($id)
    {
        $model = Abstrak::findOne($id);

        $datasubyek = DataSubyek::find()->where(['id_dokumen' => $model->id_dokumen])->all();
        $simpan = '';
        if (!empty($datasubyek)) {
            foreach ($datasubyek as $data) {
                $simpan = $simpan . $data->subyek . '-';
            }
        }

        if ($model->load(Yii::$app->request->post())) {

            $model->subjek = $simpan;

            if ($model->save()) {
                return $this->redirect(['view', 'id' => $model->id_dokumen]);
            }
        } else {
            return $this->render('abstrak/ubah-abstrak', [
                'model' => $model,
                'simpan' => $simpan,

            ]);
        }
    }

    public function actionCetakAbstrak($id)
    {

        $model = Abstrak::findOne($id);
        $content = $this->renderPartial('abstrak/cetak-abstrak', ['model' => $model]);
        $pdf = new Pdf([
            'mode' => Pdf::MODE_CORE,
            'format' => Pdf::FORMAT_FOLIO,
            'orientation' => Pdf::ORIENT_PORTRAIT,
            'destination' => Pdf::DEST_BROWSER,
            'content' => $content,

            'cssFile' => '@vendor/kartik-v/yii2-mpdf/src/assets/kv-mpdf-bootstrap.css',

            'marginFooter' => 5,

            'options' => ['title' => 'Krajee Report Title'],
            'methods' => []
        ]);

        return $pdf->render();
    }

    public function actionInactive($id)
    {
        $model = $this->findModel($id);
        $transaction = Yii::$app->db->beginTransaction();
        try {
            $model->is_publish = 0;
            if (!$model->save(false, ['is_publish', 'updated_at', '_updated_by'])) {
                throw new \RuntimeException('Status publikasi gagal disimpan.');
            }
            $this->writeAudit($model->id, 'Batalkan Publikasi');
            $transaction->commit();
            Yii::$app->session->setFlash('success', 'Publikasi Produk Hukum dibatalkan.');
        } catch (\Throwable $e) {
            $transaction->rollBack();
            Yii::error($e, __METHOD__);
            Yii::$app->session->setFlash('error', 'Publikasi Produk Hukum gagal dibatalkan.');
        }
        return $this->redirect(['index']);
    }
}
