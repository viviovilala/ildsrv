<?php

namespace frontend\tests\functional;

use frontend\tests\FunctionalTester;

/**
 * BB-32: the Tanya AI page stays usable and explains itself when the AI
 * service is unavailable. The isolated stack has no AI service at all, so
 * every request here exercises the real unavailable path; the shared Ollama
 * and the live AI service are never touched.
 */
class TanyaAiUnavailableCest
{
    public function pageRendersWithFriendlyMessage(FunctionalTester $I)
    {
        $I->amOnPage('/tanya-ai?q=tata%20naskah%20dinas&mode=search');
        $I->seeResponseCodeIs(200);
        // The form is still there, so the user can retry.
        $I->seeElement('input[name="q"]');
        $I->dontSee('Stack trace');
        $I->dontSee('Exception');
        $I->dontSee('JDIH_AI_URL');
        $I->dontSee('localhost:11434');
        $I->dontSee('OLLAMA_BASE_URL');
    }

    public function chatModeReportsUnavailable(FunctionalTester $I)
    {
        $I->amOnPage('/tanya-ai?q=Apa%20isi%20tata%20naskah%20dinas&mode=chat');
        $I->seeResponseCodeIs(200);
        $I->seeElement('input[name="q"]');
        $I->dontSee('Stack trace');
        $I->dontSee('Exception');
    }

    public function summaryWithoutDocumentShowsMessage(FunctionalTester $I)
    {
        $I->amOnPage('/tanya-ai?mode=summary');
        $I->seeResponseCodeIs(200);
        $I->see('Pilih dokumen terlebih dahulu');
        $I->dontSee('Stack trace');
    }

    public function summaryForNonPublicDocumentIsNotFound(FunctionalTester $I)
    {
        // Privacy guard: unpublished documents must not be summarisable.
        $I->amOnPage('/tanya-ai?mode=summary&id=1');
        $I->seeResponseCodeIs(404);
        $I->dontSee('Stack trace');
    }

    public function documentCatalogStillWorks(FunctionalTester $I)
    {
        $I->amOnPage('/dokumen/index');
        $I->seeResponseCodeIs(200);
    }
}
