<?php

namespace frontend\tests\functional;

use DOMDocument;
use DOMXPath;
use frontend\tests\FunctionalTester;

/**
 * Every page must emit exactly one canonical link, one og:url, at most one
 * twitter:url and exactly one description meta tag. Counted through the DOM,
 * because the layout writes attributes across multiple lines.
 */
class MetadataCest
{
    private const PAGES = ['/', '/dokumen', '/dokumen/index', '/kontak', '/tanya-ai',
        '/site/login', '/dokumen-pembentukan-puu', '/berita/index'];

    /** @return array<string,int> attribute counts keyed by xpath expression */
    private function countTags(string $html): array
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($document);

        $counts = [];
        foreach ([
            'canonical' => '//link[@rel="canonical"]',
            'og:url' => '//meta[@property="og:url"]',
            'twitter:url' => '//meta[@name="twitter:url"]',
            'description' => '//meta[@name="description"]',
        ] as $label => $expression) {
            $counts[$label] = $xpath->query($expression)->length;
        }

        return $counts;
    }

    public function pagesEmitSingleMetadataTags(FunctionalTester $I)
    {
        foreach (self::PAGES as $page) {
            $I->amOnPage($page);
            $I->seeResponseCodeIs(200);

            $counts = $this->countTags($I->grabPageSource());
            foreach (['canonical', 'description'] as $label) {
                $I->assertSame(1, $counts[$label], $page . ' => ' . $label . ' count ' . $counts[$label]);
            }
            foreach (['og:url', 'twitter:url'] as $label) {
                $I->assertLessThanOrEqual(1, $counts[$label], $page . ' => ' . $label . ' count ' . $counts[$label]);
            }
        }
    }
}
