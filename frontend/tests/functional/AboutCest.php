<?php

namespace frontend\tests\functional;

use frontend\tests\FunctionalTester;

/** The retired template "About" route now permanently redirects to /kontak. */
class AboutCest
{
    public function aboutRedirectsToInformationPage(FunctionalTester $I)
    {
        $I->amOnRoute('site/about');
        $I->seeInCurrentUrl('/kontak');
        $I->seeResponseCodeIs(200);
    }
}
