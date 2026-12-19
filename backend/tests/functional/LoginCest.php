<?php

namespace backend\tests\functional;

use backend\tests\FunctionalTester;
use common\fixtures\UserFixture;

/**
 * Backend administrator login against the real JDIH login form.
 */
class LoginCest
{
    /**
     * Load fixtures before the db transaction begins.
     *
     * @see \Codeception\Module\Yii2::loadFixtures()
     */
    public function _fixtures()
    {
        return [
            'user' => [
                'class' => UserFixture::class,
                'dataFile' => codecept_data_dir() . 'login_data.php',
            ],
        ];
    }

    public function loginUser(FunctionalTester $I)
    {
        $I->amOnPage('/site/login');
        $I->seeElement('#login-form');

        $I->fillField('#loginform-username', 'erau');
        $I->fillField('#loginform-password', 'password_0');
        $I->click('button[name=login-button]');

        $I->dontSeeElement('#login-form');
        $I->see('Sign out');
    }

    public function wrongPasswordIsRejected(FunctionalTester $I)
    {
        $I->amOnPage('/site/login');
        $I->fillField('#loginform-username', 'erau');
        $I->fillField('#loginform-password', 'not-the-password');
        $I->click('button[name=login-button]');

        $I->seeElement('#login-form');
        $I->see('Kesalahan username atau password.');
    }
}
