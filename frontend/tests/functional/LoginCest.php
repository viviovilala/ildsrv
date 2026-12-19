<?php

namespace frontend\tests\functional;

use frontend\tests\FunctionalTester;
use common\fixtures\MemberFixture;

class LoginCest
{
    public function _fixtures()
    {
        return [
            'member' => [
                'class' => MemberFixture::class,
                'dataFile' => codecept_data_dir() . 'member.php',
            ],
        ];
    }

    private function formParams(string $username, string $password): array
    {
        return [
            'MemberForm[username]' => $username,
            'MemberForm[password]' => $password,
        ];
    }

    public function emptyCredentialsAreRejected(FunctionalTester $I)
    {
        $I->amOnRoute('site/login');
        $I->submitForm('#login-form', $this->formParams('', ''));
        $I->see('Masuk');
        $I->see('Username cannot be blank.');
        $I->see('Password cannot be blank.');
    }

    public function wrongPasswordIsRejected(FunctionalTester $I)
    {
        $I->amOnRoute('site/login');
        $I->submitForm('#login-form', $this->formParams('jdih_tester', 'wrong-password'));
        $I->see('Kesalahan username atau password.');
    }

    public function unknownUserIsRejected(FunctionalTester $I)
    {
        $I->amOnRoute('site/login');
        $I->submitForm('#login-form', $this->formParams('tidak_ada_user', 'whatever'));
        $I->see('Kesalahan username atau password.');
    }
}
