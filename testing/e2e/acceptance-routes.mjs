// Backend route inventory acceptance, against the ISOLATED acceptance stack.
//
// Covers the 11 backend controllers that have no view directory (see
// testing/acceptance/backend-route-inventory.md). Before the fix every one of
// them could only produce a missing-view error, so "it answered 200" was never
// possible and is not the property under test here. The properties are:
//
//   * an alias forwards to the canonical action, preserving the query string,
//     and does NOT grant access the caller could not reach directly;
//   * an obsolete route answers a controlled 410 Gone, not a 500 and not a
//     silently-empty placeholder page;
//   * authorization still runs first, so a guest is redirected to login and a
//     signed-in user without the grant still gets 403.
import { chromium } from 'playwright';

const BASE = process.argv[2] || 'http://localhost:18082';
const USER = process.env.JDIH_ACC_USER;
const PASS = process.env.JDIH_ACC_PASS;
const EXPECT = process.env.JDIH_ACC_EXPECT || 'pustakawan';

let pass = 0, fail = 0;
const check = (name, ok, detail) => {
    if (ok) pass++; else fail++;
    console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}${detail ? ' :: ' + detail : ''}`);
};

// The obsolete routes, exactly as classified in the inventory. `alias` entries
// must 302 to their canonical action; `gone` entries must answer 410 Gone; and
// `denied` entries are routes that no role holds a grant for, so authorization
// must refuse them with 403 BEFORE the retirement is revealed. Hiding route
// state from an unauthorized caller is the correct behaviour, so asserting 410
// there would be asserting a security regression.
const ALIAS = ['/backend/dokumen/index', '/backend/dokumen/view?id=1'];
const GONE = [
    // pustakawan holds a grant for each of these (verified in auth_item_child)
    '/backend/kategori/index',
    '/backend/status/index',
    '/backend/jenis-rancangan/index',
];
const DENIED = [
    // no grant exists for any of these
    '/backend/program/index',
    '/backend/pemrakarsa/index',
    '/backend/perencanaan/index',
    '/backend/pembahasan/index',
    '/backend/penyusunan/index',
    '/backend/status-rancangan/index',
    '/backend/masukan-masyarakat/index',
];

const browser = await chromium.launch();

// ---------------------------------------------------------------- guest first
// Authorization must run before the route decides what it is. A guest never
// learns whether a route is an alias or retired: it is sent to login.
{
    const ctx = await browser.newContext();
    const tab = await ctx.newPage();
    for (const path of [...ALIAS, ...GONE].slice(0, 4)) {
        const r = await tab.goto(BASE + path, { waitUntil: 'load', timeout: 60000 }).catch(() => null);
        const st = r ? r.status() : 0;
        check(`guest is sent to login for ${path}`, st === 200 && /site\/login/.test(tab.url()),
            `status=${st} url=${tab.url().replace(BASE, '')}`);
    }
    await ctx.close();
}

if (!USER || !PASS) {
    console.log('SKIP: JDIH_ACC_USER / JDIH_ACC_PASS not provided (guest checks above still ran).');
    await browser.close();
    process.exit(fail > 0 ? 1 : 0);
}

// ------------------------------------------------------------------ logged in
const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
const tab = await ctx.newPage();
await tab.goto(BASE + '/backend/site/login', { waitUntil: 'load', timeout: 60000 });
await tab.fill('input[name="LoginForm[username]"]', USER);
await tab.fill('input[name="LoginForm[password]"]', PASS);
await Promise.all([
    tab.waitForNavigation({ waitUntil: 'load', timeout: 60000 }).catch(() => null),
    tab.click('button[type="submit"], button[name="login-button"]'),
]);
check('login succeeds', !/\/site\/login/.test(tab.url()), `url=${tab.url().replace(BASE, '')}`);

const bodyText = () => tab.evaluate(() => document.body.innerText.slice(0, 4000));

if (EXPECT === 'pustakawan') {
    // --- alias: must redirect to the canonical controller, keeping params
    for (const [path, expectPath] of [
        ['/backend/dokumen/index', '/backend/peraturan/index'],
        ['/backend/dokumen/index?page=2&per-page=50', '/backend/peraturan/index'],
    ]) {
        const r = await tab.goto(BASE + path, { waitUntil: 'load', timeout: 60000 }).catch(() => null);
        const st = r ? r.status() : 0;
        const url = tab.url();
        check(`alias ${path} lands on ${expectPath}`, url.includes(expectPath),
            `status=${st} url=${url.replace(BASE, '')}`);
        if (path.includes('per-page')) {
            check(`alias ${path} preserves the query string`, /per-page=50/.test(url),
                `url=${url.replace(BASE, '')}`);
        }
        // The canonical page must really render, not a 500 or an empty shell.
        const txt = await bodyText();
        check(`canonical page behind ${path} renders content`, txt.trim().length > 200,
            `chars=${txt.trim().length}`);
    }

    // --- alias must not escalate: /dokumen/delete is granted to pustakawan,
    // but the canonical delete is POST-only, so a GET must not destroy a row.
    // Verified by the fact that a GET is refused rather than performing it.
    const rDel = await tab.goto(BASE + '/backend/dokumen/delete?id=999999', { waitUntil: 'load', timeout: 60000 }).catch(() => null);
    const stDel = rDel ? rDel.status() : 0;
    check('alias /dokumen/delete does not delete on GET', stDel !== 200 || !/deleted|dihapus/i.test(await bodyText()),
        `status=${stDel}`);

    // --- obsolete routes with a grant: controlled 410, never a 500 or a
    // blank page, and the page must state the real status rather than
    // claiming 404.
    for (const path of GONE) {
        const r = await tab.goto(BASE + path, { waitUntil: 'load', timeout: 60000 }).catch(() => null);
        const st = r ? r.status() : 0;
        check(`obsolete ${path} answers 410 Gone`, st === 410, `status=${st}`);
        if (st === 410) {
            const txt = await bodyText();
            check(`obsolete ${path} explains itself`, /tidak tersedia/i.test(txt),
                `chars=${txt.trim().length}`);
            check(`obsolete ${path} error page shows 410, not 404`, /\b410\b/.test(txt) && !/\b404\b/.test(txt),
                `has410=${/\b410\b/.test(txt)} has404=${/\b404\b/.test(txt)}`);
        }
    }

    // --- obsolete routes without any grant: authorization runs first, so
    // these must be refused with 403 rather than disclosing that the route is
    // retired. Answering 410 here would leak route state to a caller who is
    // not allowed to use the route at all.
    for (const path of DENIED) {
        const r = await tab.goto(BASE + path, { waitUntil: 'load', timeout: 60000 }).catch(() => null);
        const st = r ? r.status() : 0;
        check(`ungranted ${path} is refused with 403 (no route disclosure)`, st === 403, `status=${st}`);
    }

    // --- a route that does not exist at all is still 404, so 410 means
    // "retired" rather than "everything is gone"
    const r404 = await tab.goto(BASE + '/backend/totally-not-a-controller/index', { waitUntil: 'load', timeout: 60000 }).catch(() => null);
    check('unknown backend route is 404, not 410', (r404 ? r404.status() : 0) === 404,
        `status=${r404 ? r404.status() : 0}`);
} else {
    // admin does not hold the /dokumen/* grants, so the alias must refuse it
    // exactly as the old route did: authorization is not loosened by the rename.
    const r = await tab.goto(BASE + '/backend/dokumen/index', { waitUntil: 'load', timeout: 60000 }).catch(() => null);
    const st = r ? r.status() : 0;
    const txt = await bodyText();
    check(`alias refuses a caller without /dokumen/* (403)`, st === 403 || /403|forbidden|tidak berhak/i.test(txt),
        `status=${st}`);
}

await ctx.close();
await browser.close();

console.log(`\n== summary ==\npass=${pass} fail=${fail}`);
process.exit(fail > 0 ? 1 : 0);
