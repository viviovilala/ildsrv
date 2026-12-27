// Backend RBAC + admin route probe using a real authenticated session.
// Credentials are read from environment variables and never printed.
import { chromium } from 'playwright';

const BASE = process.argv[2] || 'http://localhost:18080';
const USER = process.env.JDIH_TEST_ADMIN_USER;
const PASS = process.env.JDIH_TEST_ADMIN_PASS;

if (!USER || !PASS) {
    console.log('SKIP: JDIH_TEST_ADMIN_USER / JDIH_TEST_ADMIN_PASS not provided.');
    process.exit(0);
}

let failures = 0;
const check = (name, ok, detail) => {
    console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}${detail ? ' :: ' + detail : ''}`);
    if (!ok) failures++;
};

const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
const tab = await ctx.newPage();

await tab.goto(BASE + '/backend/site/login', { waitUntil: 'load', timeout: 60000 });
const hasForm = await tab.evaluate(() => !!document.querySelector('input[name*="username" i], input[name*="Username"]'));
check('backend login form rendered', hasForm);

await tab.fill('input[name="LoginForm[username]"], input[name="username"]', USER);
await tab.fill('input[name="LoginForm[password]"], input[name="password"]', PASS);
await Promise.all([
    tab.waitForNavigation({ waitUntil: 'load', timeout: 60000 }).catch(() => {}),
    tab.click('button[type="submit"], input[type="submit"]'),
]);
const url = tab.url();
const loggedIn = !/site\/login/.test(url);
check('admin authenticated', loggedIn, url.replace(BASE, ''));

if (loggedIn) {
    const routes = [
        '/backend/site/index',
        '/backend/user/index',
        '/backend/verifikasi/index',
        '/backend/dokumen/index',
        '/backend/frontend-config/upload',
    ];
    for (const r of routes) {
        const res = await tab.goto(BASE + r, { waitUntil: 'load', timeout: 60000 }).catch(() => null);
        const status = res ? res.status() : 0;
        const body = await tab.content();
        const isError = /not authorized|Forbidden|#403/i.test(body) && status !== 200;
        check(`GET ${r}`, status === 200 && !isError, `status=${status}`);
    }

    // VerbFilter: destructive actions must reject GET.
    for (const r of ['/backend/user/delete?id=999999', '/backend/verifikasi/active?id=999999']) {
        const res = await tab.goto(BASE + r, { waitUntil: 'load', timeout: 60000 }).catch(() => null);
        const status = res ? res.status() : 0;
        check(`GET ${r} rejected (VerbFilter)`, status === 405 || status === 400, `status=${status}`);
    }
}
await browser.close();
process.exit(failures === 0 ? 0 : 1);
