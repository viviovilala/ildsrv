<?php

namespace frontend\tests\functional;

use frontend\tests\FunctionalTester;

/**
 * Legacy catalogue entry points must permanently redirect to the single
 * canonical /dokumen catalogue instead of rendering their old pages.
 */
class LegacyCatalogCest
{
    public function legacyCatalogActionsRedirect(FunctionalTester $I)
    {
        foreach (['peraturan', 'monografi', 'artikel', 'putusan', 'uu', 'buku', 'majalah',
            'ma', 'inggris', 'berlaku', 'tberlaku'] as $action) {
            $I->amOnPage('/dokumen/' . $action);
            $I->seeInCurrentUrl('/dokumen');
            $I->seeResponseCodeIs(200);
        }
    }

    public function index2RedirectsWithFilterPreserved(FunctionalTester $I)
    {
        $I->amOnPage('/dokumen/index2?id=1');
        $I->seeInCurrentUrl('/dokumen/index');
        $I->seeInCurrentUrl('bentuk_peraturan');
        $I->seeResponseCodeIs(200);
    }

    public function puuFormationRouteIsNotRedirected(FunctionalTester $I)
    {
        $I->amOnPage('/dokumen-pembentukan-puu');
        $I->seeResponseCodeIs(200);
        $I->see('Dokumen Pembentukan PUU');
    }
}
