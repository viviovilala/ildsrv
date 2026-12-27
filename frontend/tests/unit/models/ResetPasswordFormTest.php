<?php

namespace frontend\tests\unit\models;

use common\fixtures\UserFixture;
use frontend\models\ResetPasswordForm;

class ResetPasswordFormTest extends \Codeception\Test\Unit
{
    /**
     * @var \frontend\tests\UnitTester
     */
    protected $tester;


    public function _before()
    {
        $this->tester->haveFixtures([
            'user' => [
                'class' => UserFixture::className(),
                'dataFile' => codecept_data_dir() . 'user.php'
            ],
        ]);
    }

    public function testResetWrongToken()
    {
        foreach (['', 'notexistingtoken_1391882543'] as $token) {
            try {
                new ResetPasswordForm($token);
                $this->fail('Expected yii\base\InvalidParamException for token: ' . var_export($token, true));
            } catch (\yii\base\InvalidParamException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
    }

    public function testResetCorrectToken()
    {
        $user = $this->tester->grabFixture('user', 0);
        $form = new ResetPasswordForm($user['password_reset_token']);
        $this->assertTrue($form->resetPassword());
    }

}
