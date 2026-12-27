// Six-viewport regression sweep for the JDIH UPNVJT frontend.
// Verifies horizontal overflow, splash lifecycle, canonical tag count,
// heading order and capture screenshots for the acceptance report.
// Usage: node testing/e2e/viewport-sweep.mjs [baseUrl] [outDir]
import { chromium } from 'playwright';
import { mkdirSync } from 'node:fs';
import { join } from 'node:path';

const BASE = process.argv[2] || 'http://localhost:18080';
const OUT = process.argv[3] || join(process.cwd(), 'screenshots', 'final-6view');
mkdirSync(OUT, { recursive: true });

// The detail page is the restricted document 5181 on the production stack: its
// metadata is public but its attachment is not, which is exactly the privacy
// case this sweep covers. Override with JDIH_SWEEP_DETAIL when the stack under
// test has no published documents (the synthetic acceptance database has none,
// so every detail request 404s there).
const DETAIL_PATH = process.env.JDIH_SWEEP_DETAIL || '/dokumen/view?id=5181';

const VIEWPORTS = [
    { name: '1920x1080', width: 1920, height: 1080 },
    { name: '1440x900', width: 1440, height: 900 },
    { name: '1280x720', width: 1280, height: 720 },
    { name: '768x1024', width: 768, height: 1024 },
    { name: '390x844', width: 390, height: 844 },
    { name: '360x800', width: 360, height: 800 },
];

const PAGES = [
    { name: 'home', path: '/' },
    { name: 'dokumen', path: '/dokumen' },
    { name: 'detail', path: DETAIL_PATH },
    { name: 'tanya-ai', path: '/tanya-ai' },
    { name: 'berita', path: '/berita/index' },
];

const results = [];
let failures = 0;

function record(view, page, check, ok, detail) {
    results.push({ view: view.name, page: page.name, check, ok, detail });
    if (!ok) failures++;
}

const browser = await chromium.launch();
try {
    for (const view of VIEWPORTS) {
        const context = await browser.newContext({
            viewport: { width: view.width, height: view.height },
            reducedMotion: 'no-preference',
        });
        for (const page of PAGES) {
            const tab = await context.newPage();
            const cdp = await context.newCDPSession(tab);
            await cdp.send('Network.enable');
            await cdp.send('Network.setCacheDisabled', { cacheDisabled: true });
            const consoleErrors = [];
            tab.on('console', (m) => { if (m.type() === 'error') consoleErrors.push(m.text()); });
            tab.on('pageerror', (e) => consoleErrors.push('pageerror: ' + e.message));

            const response = await tab.goto(BASE + page.path, { waitUntil: 'load', timeout: 60000 });
            record(view, page, 'http', response && response.status() === 200, `status=${response ? response.status() : 'none'}`);

            // Splash must not survive: it is one overlay that removes itself.
            await tab.waitForTimeout(2500);
            const splashVisible = await tab.evaluate(() => {
                const el = document.querySelector('.jdih-splash, #jdih-splash');
                if (!el) return false;
                const cs = getComputedStyle(el);
                return cs.display !== 'none' && cs.visibility !== 'hidden' && cs.opacity !== '0'
                    && el.getAttribute('aria-hidden') !== 'true';
            });
            record(view, page, 'splash-dismissed', splashVisible === false, `visible=${splashVisible}`);

            // Content must be reachable, not covered by an overlay.
            const blocked = await tab.evaluate(() => {
                const el = document.elementFromPoint(window.innerWidth / 2, window.innerHeight / 2);
                if (!el) return 'none';
                const overlay = el.closest('.jdih-splash, .jdih-preloader, [data-blocking-overlay]');
                return overlay ? overlay.className : null;
            });
            record(view, page, 'interaction-unblocked', blocked === null, `center=${blocked}`);

            // No horizontal overflow.
            const overflow = await tab.evaluate(() => ({
                scrollW: document.documentElement.scrollWidth,
                clientW: document.documentElement.clientWidth,
            }));
            const overflowPx = overflow.scrollW - overflow.clientW;
            record(view, page, 'no-horizontal-overflow', overflowPx <= 1,
                `scrollWidth=${overflow.scrollW} clientWidth=${overflow.clientW} delta=${overflowPx}`);

            // Exactly one canonical tag on pages that declare one.
            const canonical = await tab.evaluate(() => document.querySelectorAll('link[rel="canonical"]').length);
            record(view, page, 'canonical-at-most-one', canonical <= 1, `count=${canonical}`);

            // Heading order sanity: exactly one h1.
            const h1 = await tab.evaluate(() => document.querySelectorAll('h1').length);
            record(view, page, 'single-h1', h1 === 1, `h1=${h1}`);

            // Tap targets for interactive controls on mobile widths.
            if (view.width <= 768) {
                const small = await tab.evaluate(() => {
                    const bad = [];
                    document.querySelectorAll('a[href], button').forEach((el) => {
                        const r = el.getBoundingClientRect();
                        if (r.width === 0 || r.height === 0) return;
                        const cs = getComputedStyle(el);
                        if (cs.visibility === 'hidden') return;
                        if (el.closest('.jdih-splash')) return;
                        // Skip invisible accessibility affordances (skip link).
                        if (cs.clip === 'rect(0px, 0px, 0px, 0px)' || el.classList.contains('visually-hidden-focusable')) return;
                        // WCAG 2.2 target size applies to controls, not links inside prose.
                        if (el.tagName === 'A' && el.closest('p, li, .jdih-article-body, .document-detail-body')) return;
                        // Breadcrumb and inline metadata links are navigational text, not controls.
                        if (el.tagName === 'A' && el.closest('.breadcrumb, nav[aria-label*="readcrumb" i], dt')) return;
                        if (el.tagName === 'A' && el.parentElement && el.parentElement.tagName === 'SPAN'
                            && el.parentElement.textContent.includes('›')) return;
                        // A link that fills a heading is the card's title link, not a control.
                        if (el.tagName === 'A' && el.parentElement
                            && /^H[1-6]$/.test(el.parentElement.tagName)
                            && el.textContent.trim() === el.parentElement.textContent.trim()) return;
                        if (r.width < 44 || r.height < 44) {
                            bad.push((el.tagName + '.' + (el.className || '')).slice(0, 60) + ` ${Math.round(r.width)}x${Math.round(r.height)}`);
                        }
                    });
                    return bad;
                });
                record(view, page, 'tap-targets', small.length === 0, small.length ? small.slice(0, 6).join(' | ') : 'all >=44px');
            }

            // The fixed Tanya AI control must not cover text or icons. It is a
            // 44x44 circle from 900px down, but it was once a 127px pill there
            // and covered the third homepage statistic tile.
            const covered = await tab.evaluate(() => {
                const fl = document.querySelector('.jdih-ai-float');
                if (!fl) return [];
                const f = fl.getBoundingClientRect();
                const hits = [];
                const overlaps = (b) => Math.max(0, Math.min(f.x + f.width, b.x + b.width) - Math.max(f.x, b.x)) > 0
                    && Math.max(0, Math.min(f.y + f.height, b.y + b.height) - Math.max(f.y, b.y)) > 0;

                const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
                let node;
                while ((node = walker.nextNode())) {
                    const text = node.textContent.trim();
                    if (!text) continue;
                    const el = node.parentElement;
                    if (!el || el.closest('.jdih-ai-float, .jdih-splash, .mobile-nav, script, style')) continue;
                    const cs = getComputedStyle(el);
                    if (cs.visibility === 'hidden' || cs.display === 'none' || cs.opacity === '0') continue;
                    const range = document.createRange();
                    range.selectNodeContents(node);
                    for (const box of range.getClientRects()) {
                        if (box.width >= 2 && box.height >= 2 && overlaps(box)) {
                            hits.push('text "' + text.slice(0, 30) + '"');
                        }
                    }
                }
                document.querySelectorAll('i, .home-stat i').forEach((el) => {
                    if (el.closest('.jdih-ai-float')) return;
                    const b = el.getBoundingClientRect();
                    if (b.width >= 4 && b.height >= 4 && overlaps(b)) {
                        hits.push('icon ' + (el.className || '').toString().slice(0, 40));
                    }
                });
                return [...new Set(hits)];
            });
            record(view, page, 'float-hides-nothing', covered.length === 0,
                covered.length ? covered.slice(0, 4).join(' | ') : 'clear');

            record(view, page, 'no-console-errors', consoleErrors.length === 0,
                consoleErrors.slice(0, 3).join(' | ') || 'clean');

            await tab.screenshot({ path: join(OUT, `${page.name}-${view.name}.png`), fullPage: false });
            await tab.close();
        }
        await context.close();
    }
} finally {
    await browser.close();
}

const summary = {};
for (const r of results) {
    summary[r.check] = summary[r.check] || { pass: 0, fail: 0 };
    summary[r.check][r.ok ? 'pass' : 'fail']++;
}

console.log('\n== viewport sweep summary ==');
for (const [check, s] of Object.entries(summary)) {
    console.log(`${s.fail === 0 ? 'PASS' : 'FAIL'}  ${check}: ${s.pass} pass / ${s.fail} fail`);
}
const failed = results.filter((r) => !r.ok);
if (failed.length) {
    console.log('\n== failures ==');
    for (const f of failed) console.log(`${f.view} ${f.page} ${f.check} :: ${f.detail}`);
}
console.log(`\nscreenshots: ${OUT}`);
process.exit(failures === 0 ? 0 : 1);
