// Splash / loading-overlay state matrix: reduced motion, storage denied, no-JS.
import { chromium } from 'playwright';

const BASE = 'http://localhost:18080';
let failures = 0;
const check = (name, ok, detail) => {
    console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}${detail ? ' :: ' + detail : ''}`);
    if (!ok) failures++;
};

const browser = await chromium.launch();
try {
    // 1. Normal: splash appears then removes itself, and does not return.
    {
        const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
        const tab = await ctx.newPage();
        await tab.goto(BASE + '/', { waitUntil: 'domcontentloaded' });
        const gone = await tab.waitForFunction(() => {
            const el = document.querySelector('.jdih-splash, #jdih-splash');
            if (!el) return true;
            const cs = getComputedStyle(el);
            return cs.display === 'none' || cs.visibility === 'hidden' || cs.opacity === '0' || el.getAttribute('aria-hidden') === 'true';
        }, { timeout: 9000 }).then(() => true).catch(() => false);
        check('splash dismissed within 9s', gone);
        await tab.reload({ waitUntil: 'load' });
        await tab.waitForTimeout(1500);
        const stillGone = await tab.evaluate(() => {
            const el = document.querySelector('.jdih-splash, #jdih-splash');
            if (!el) return true;
            const cs = getComputedStyle(el);
            return cs.display === 'none' || cs.visibility === 'hidden' || cs.opacity === '0' || el.getAttribute('aria-hidden') === 'true';
        });
        check('splash does not return after reload', stillGone);
        await ctx.close();
    }

    // 2. Reduced motion: must still dismiss, and quickly.
    {
        const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' });
        const tab = await ctx.newPage();
        const started = Date.now();
        await tab.goto(BASE + '/', { waitUntil: 'domcontentloaded' });
        const gone = await tab.waitForFunction(() => {
            const el = document.querySelector('.jdih-splash, #jdih-splash');
            if (!el) return true;
            const cs = getComputedStyle(el);
            return cs.display === 'none' || cs.visibility === 'hidden' || cs.opacity === '0' || el.getAttribute('aria-hidden') === 'true';
        }, { timeout: 5000 }).then(() => true).catch(() => false);
        check('reduced-motion splash dismissed', gone, `${Date.now() - started}ms`);
        await ctx.close();
    }

    // 3. Storage denied: splash must be skipped, never a permanent overlay.
    {
        const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
        const tab = await ctx.newPage();
        await tab.addInitScript(() => {
            const deny = () => { throw new Error('storage denied'); };
            try { Object.defineProperty(window, 'localStorage', { get: deny }); } catch {}
            try { Object.defineProperty(window, 'sessionStorage', { get: deny }); } catch {}
        });
        await tab.goto(BASE + '/', { waitUntil: 'load' });
        await tab.waitForTimeout(2000);
        const gone = await tab.evaluate(() => {
            const el = document.querySelector('.jdih-splash, #jdih-splash');
            if (!el) return true;
            const cs = getComputedStyle(el);
            return cs.display === 'none' || cs.visibility === 'hidden' || cs.opacity === '0' || el.getAttribute('aria-hidden') === 'true';
        });
        const contentVisible = await tab.evaluate(() => {
            const h1 = document.querySelector('h1');
            return !!h1 && h1.getBoundingClientRect().height > 0;
        });
        check('storage denied: no permanent splash', gone);
        check('storage denied: content rendered', contentVisible);
        await ctx.close();
    }

    // 4. JavaScript disabled: content must render with no splash overlay.
    {
        const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, javaScriptEnabled: false });
        const tab = await ctx.newPage();
        await tab.goto(BASE + '/', { waitUntil: 'load' });
        const state = await tab.evaluate(() => ({
            h1: !!document.querySelector('h1'),
            splash: (() => {
                const el = document.querySelector('.jdih-splash, #jdih-splash');
                if (!el) return 'absent';
                const cs = getComputedStyle(el);
                return (cs.display === 'none' || cs.visibility === 'hidden' || cs.opacity === '0') ? 'hidden' : 'visible';
            })(),
        }));
        check('no-JS: content rendered', state.h1);
        check('no-JS: no blocking overlay', state.splash !== 'visible', state.splash);
        await ctx.close();
    }
} finally {
    await browser.close();
}
console.log(`\n${failures === 0 ? 'ALL PASS' : failures + ' FAILED'}`);
process.exit(failures === 0 ? 0 : 1);
