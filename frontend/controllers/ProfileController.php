<?php


namespace frontend\controllers;

use Yii;

use backend\models\Circulation;
use backend\models\Member;
use backend\models\CirculationSearch;
use yii\data\ActiveDataProvider;
use yii\web\UploadedFile;
use backend\web\components\FileHelper;
use yii\filters\AccessControl;

class ProfileController extends \yii\web\Controller
{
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
        $searchModel = new CirculationSearch(['id' => \Yii::$app->user->identity->id, 'status' => 0]);

        $dataProvider = $searchModel->search(Yii::$app->request->queryParams);
        $model = Circulation::find()->where(['member_id' => \Yii::$app->user->identity->id, 'status' => 1])->all();
        $model2 = Circulation::find()->where(['member_id' => \Yii::$app->user->identity->id, 'status' => 0])->all();

        return $this->render('index-peminjaman', ['model' => $model, 'model2' => $model2]);
    }


    public function actionProfile()
    {
        $model = Member::find()->where(['id' => \Yii::$app->user->identity->id])->one();
        $dataProvider = new ActiveDataProvider([
            'query' => Circulation::find()->where(['id' => \Yii::$app->user->identity->id, 'status' => 1]),
            'pagination' => ['pageSize' => 10]
        ]);
        if (!empty($model)) {
            return $this->render('profile', ['model' => $model, 'dataProvider' => $dataProvider,]);
        } else {
            return $this->render('profile2');
        }
    }

    public function actionUpdate($id)
    {
        $model = Member::find()->where(['id' => \Yii::$app->user->identity->id])->one();
        $old_image = $model->member_image;

        if ($model->load(Yii::$app->request->post())) {
            $image = UploadedFile::getInstance($model, 'member_image');
            if (!empty($image)) {
                $model->member_image = FileHelper::sanitizeFilename($image->name);
                $path = Yii::getAlias('@common') . '/dokumen/' . $model->member_image;
                $image->saveAs($path);
            }else{
                $model->member_image=$old_image;
            }

            if ($model->save()){


            Yii::$app->session->setFlash('success', 'Data Member berhasil diubah');
            return $this->redirect(['profile', 'id' => $model->id]);
        } 
        }else {
            return $this->render('update-member', [
                'model' => $model,
            ]);
        }
    }  

    public function actionPassword($id)
    {
        $model = Member::find()->where(['id' => \Yii::$app->user->identity->id])->one();

        // Snapshot the STORED hash before load(), because $model->password_hash
        // is the attribute the new plaintext is bound to. If load() runs first it
        // overwrites password_hash with the submitted new password, and a later
        // validatePassword($current, $model->password_hash) would then compare the
        // current password against attacker-controlled plaintext instead of the
        // real bcrypt hash (raising "Hash is invalid" on every attempt and
        // breaking the change outright).
        $currentHash = (string) $model->password_hash;

        if ($model->load(Yii::$app->request->post())) {
            // Re-authenticate: a credential change must prove knowledge of the
            // current password (defends a hijacked session from silently taking
            // over the account). The plaintext arrives in a dedicated POST field,
            // never persisted to the model.
            $current = (string) Yii::$app->request->post('current_password', '');
            if ($current === '' || $currentHash === '' || !Yii::$app->security->validatePassword($current, $currentHash)) {
                $model->addError('password_hash', 'Password saat ini salah.');
                return $this->render('update-password', ['model' => $model]);
            }

            $newPlaintext = (string) $model->password_hash;
            $model->password_hash = Yii::$app->security->generatePasswordHash($newPlaintext);
            // Rotate the auth key in the same save so any outstanding
            // "remember me" cookie for this account stops validating.
            $model->generateAuthKey();

            if ($model->save()) {
                // The auth key was rotated above, so any outstanding "remember
                // me" cookie for this account (another device / stolen cookie)
                // stops validating on its next request. The current session
                // remains valid for this request; the member re-authenticates
                // normally afterwards. No re-login() is issued so we do not
                // immediately mint a fresh long-lived cookie.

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
