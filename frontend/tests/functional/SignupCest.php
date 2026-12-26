<?php

namespace frontend\tests\functional;

use frontend\tests\FunctionalTester;

/**
 * The public registration route was removed from this JDIH deployment
 * (accounts are created by administrators in the backend). Keep this file a
 * placeholder only if the route ever returns; otherwise there is nothing to
 * test here.
 */
class SignupCest
{
    public function publicRegistrationIsNotExposed(FunctionalTester $I)
    {
        $I->amOnPage('/site/signup');
        $I->seeResponseCodeIs(404);
    }
}
