<?php

class DokumenPembentukanPuuCest
{
    public function groupLandingReturnsOk(\frontend\tests\FunctionalTester $I): void
    {
        $I->amOnPage('/dokumen-pembentukan-puu');
        $I->seeResponseCodeIs(200);
        $I->see('Dokumen Pembentukan PUU');
    }

    public function unknownSlugReturns404(\frontend\tests\FunctionalTester $I): void
    {
        $I->amOnPage('/dokumen-pembentukan-puu/buku-hukum');
        $I->seeResponseCodeIs(404);
    }

    public function numericSlugNotUsedAsId(\frontend\tests\FunctionalTester $I): void
    {
        $I->amOnPage('/dokumen-pembentukan-puu/78');
        $I->seeResponseCodeIs(404);
    }
}
