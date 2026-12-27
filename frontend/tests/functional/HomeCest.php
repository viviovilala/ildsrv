<?php

namespace frontend\tests\functional;

use frontend\tests\FunctionalTester;

class HomeCest
{
    public function homepageLoads(FunctionalTester $I)
    {
        $I->amOnPage('/');
        $I->seeResponseCodeIs(200);
        $I->seeElement('header.jdih-public-header');
        $I->seeElement('main#main-content');
        $I->seeElement('footer');
    }

    public function navigationAndQuickLinksResolve(FunctionalTester $I)
    {
        $I->amOnPage('/');
        $I->seeLink('Produk Hukum');
        $I->click('Produk Hukum');
        $I->seeInCurrentUrl('/dokumen');
        $I->seeResponseCodeIs(200);

        $I->amOnPage('/');
        $I->seeLink('Berita');
        $I->click('Berita');
        $I->seeInCurrentUrl('/berita');
        $I->seeResponseCodeIs(200);
    }

    public function catalogSearchFormWorks(FunctionalTester $I)
    {
        $I->amOnPage('/dokumen');
        $I->seeElement('form[role="search"] input[name="DokumenSearch[judul]"]');
    }
}
