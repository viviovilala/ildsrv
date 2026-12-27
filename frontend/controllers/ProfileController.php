<?php

namespace frontend\controllers;

use Yii;
use backend\models\Circulation;
use backend\models\Member;
use backend\models\CirculationSearch;
use yii\data\ActiveDataProvider;
use yii\web\UploadedFile;
use yii\web\NotFoundHttpException;
use backend\web\components\FileHelper;
use yii\filters\AccessControl;

class ProfileController extends \yii\web\Controller
{
    private const ALLOWED_PROFILE_ATTRIBUTES = [
        'member_name',
        'gender',
        'birth_date',
        'member_address',
        'member_email',
        'postal_code',
        'inst_name',
        'phone_number',
        'fax_number',
        'member_notes',
    ];

    private const ALLOWED_IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];
    private const ALLOWED_IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp'];
    private const MAX_IMAGE_BYTES = 2097152; // 2 MiB

    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::className(),
                'rules' => [
                    [
                        'allow' => true,
                        'roles' => ['@'],
                    ],
                ],
            ],
        ];
    }

    public function actionIndex()
    {
        return $this->render('index');
    }

    public function actionPeminjaman()
    {
        $searchModel = new CirculationSearch(['member_id' => \Yii::$app->user->identity->id, 'status' => 0]);

        $dataProvider = $searchModel->search(Yii::$app->request->queryParams);
        $model = Circulation::find()->where(['member_id' => \Yii::$app->user->identity->id, 'status' => 1])->all();
        $model2 = Circulation::find()->where(['member_id' => \Yii::$app->user->identity->id, 'status' => 0])->all();

        return $this->render('index-peminjaman', ['model' => $model, 'model2' => $model2]);
    }

    public function actionProfile()
    {
        $model = Member::find()->where(['id' => \Yii::$app->user->identity->id])->one();
        $dataProvider = new ActiveDataProvider([
            'query' => Circulation::find()->where(['member_id' => \Yii::$app->user->identity->id, 'status' => 1]),
            'pagination' => ['pageSize' => 10]
        ]);
        if (!empty($model)) {
            return $this->render('profile', ['model' => $model, 'dataProvider' => $dataProvider]);
        } else {
            return $this->render('profile2');
        }
    }

    public function actionUpdate($id)
    {
        $model = Member::find()->where(['id' => \Yii::$app->user->identity->id])->one();
        if ($model === null) {
            throw new NotFoundHttpException('Profil member tidak ditemukan.');
        }

        $old_image = $model->member_image;

        if (Yii::$app->request->isPost) {
            // Restrict mass assignment to safe profile fields only; never allow
            // overwriting status, password_hash, auth_key, member_type_id, or username.
            $posted = Yii::$app->request->post($model->formName(), []);
            if (is_array($posted)) {
                $safeData = array_intersect_key($posted, array_flip(self::ALLOWED_PROFILE_ATTRIBUTES));
                $model->setAttributes($safeData, true);
            }

            $image = UploadedFile::getInstance($model, 'member_image');
            $targetPath = null;
            if (!empty($image)) {
                $ext = strtolower((string) $image->extension);
                $imageInfo = is_file($image->tempName) ? @getimagesize($image->tempName) : false;
                $mime = is_array($imageInfo) && isset($imageInfo['mime']) ? strtolower((string) $imageInfo['mime']) : '';

                if (
                    !in_array($ext, self::ALLOWED_IMAGE_EXTENSIONS, true)
                    || !in_array($mime, self::ALLOWED_IMAGE_MIMES, true)
                    || (int) $image->size <= 0
                    || (int) $image->size > self::MAX_IMAGE_BYTES
                ) {
                    $model->member_image = $old_image;
                    $model->addError('member_image', 'Foto profil harus berupa gambar JPG, PNG, atau WEBP maksimal 2 MB.');
                    return $this->render('update-member', ['model' => $model]);
                }

                $safeName = FileHelper::sanitizeFilename('member-' . (int) $model->id . '-' . bin2hex(random_bytes(8)) . '.' . $ext);
                $model->member_image = $safeName;
                $targetPath = Yii::getAlias('@common') . '/dokumen/' . $safeName;
            } else {
                $model->member_image = $old_image;
            }

            if ($model->validate()) {
                if (!empty($image) && $targetPath !== null && !$image->saveAs($targetPath)) {
                    $model->member_image = $old_image;
                    $model->addError('member_image', 'Gagal menyimpan foto profil.');
                    return $this->render('update-member', ['model' => $model]);
                }

                if ($model->save(false)) {
                    Yii::$app->session->setFlash('success', 'Data Member berhasil diubah');
                    return $this->redirect(['profile', 'id' => $model->id]);
                }
            }

            return $this->render('update-member', [
                'model' => $model,
            ]);
        }

        return $this->render('update-member', [
            'model' => $model,
        ]);
    }

    public function actionPassword($id)
    {
        $model = Member::find()->where(['id' => \Yii::$app->user->identity->id])->one();
        if ($model === null) {
            throw new NotFoundHttpException('Profil member tidak ditemukan.');
        }

        // Snapshot the STORED hash before load(), because $model->password_hash
        // is the attribute the new plaintext is bound to.
        $currentHash = (string) $model->password_hash;

        if ($model->load(Yii::$app->request->post())) {
            $current = (string) Yii::$app->request->post('current_password', '');
            if ($current === '' || $currentHash === '' || !Yii::$app->security->validatePassword($current, $currentHash)) {
                $model->addError('password_hash', 'Password saat ini salah.');
                return $this->render('update-password', ['model' => $model]);
            }

            $newPlaintext = (string) $model->password_hash;
            $model->password_hash = Yii::$app->security->generatePasswordHash($newPlaintext);
            $model->generateAuthKey();

            if ($model->save()) {
                Yii::$app->session->setFlash('success', 'Password Member berhasil diubah');
                return $this->redirect(['profile', 'id' => $model->id]);
            }
        } else {
            return $this->render('update-password', [
                'model' => $model,
            ]);
        }
    }
}
