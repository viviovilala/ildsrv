<?php

namespace frontend\tests\functional;

use frontend\tests\FunctionalTester;

/** Public information/contact pages of the real JDIH frontend. */
class ContactCest
{
    public function informationPageReturnsOk(FunctionalTester $I)
    {
        $I->amOnRoute('site/kontak');
        $I->seeResponseCodeIs(200);
        $I->see('JDIH', 'title');
    }

    public function shortKontakAliasServesSamePage(FunctionalTester $I)
    {
        $I->amOnPage('/kontak');
        $I->seeResponseCodeIs(200);
    }

    public function puuFormationLandingReturnsOk(FunctionalTester $I)
    {
        $I->amOnPage('/dokumen-pembentukan-puu');
        $I->seeResponseCodeIs(200);
    }
}
