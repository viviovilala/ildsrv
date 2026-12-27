// Authenticated backend acceptance against the ISOLATED acceptance stack
// (http://localhost:18082, see testing/acceptance/README.md). Credentials are
// synthetic accounts created by testing/acceptance/run-acceptance.ps1 in a
// throwaway database; they are never used against production and never printed.
//
// The assertions encode the REAL RBAC matrix, verified against production:
//   admin       -> /admin/*, /site/index, /site/logout, /berita/*, /peraturan/*,
//                  /catatan-verifikasi/*, /circulation/*, /laporan/*,
//                  /survey-kepuasan/*, /tipe-dokumen/*, /visitor-report/*
//   pustakawan  -> /dokumen/* and ~370 document routes
// A user with no role gets no backend access at all.
import { chromium } from 'playwright';

const BASE = process.argv[2] || 'http://localhost:18082';
const USER = process.env.JDIH_ACC_USER;
const PASS = process.env.JDIH_ACC_PASS;
const EXPECT = process.env.JDIH_ACC_EXPECT || 'admin'; // admin | norole

if (!USER || !PASS) {
    console.log('SKIP: JDIH_ACC_USER / JDIH_ACC_PASS not provided.');
    process.exit(0);
}

let pass = 0, fail = 0;
const check = (name, ok, detail) => {
    if (ok) pass++; else fail++;
    console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}${detail ? ' :: ' + detail : ''}`);
};
const status = (r) => (r ? r.status() : 'none');

const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
const tab = await ctx.newPage();

// --- Login ---------------------------------------------------------------
await tab.goto(BASE + '/backend/site/login', { waitUntil: 'load', timeout: 60000 });
check('backend login form rendered',
    await tab.evaluate(() => !!document.querySelector('input[name="LoginForm[username]"]')));

await tab.fill('input[name="LoginForm[username]"]', USER);
await tab.fill('input[name="LoginForm[password]"]', PASS);
await Promise.all([
    tab.waitForNavigation({ waitUntil: 'load', timeout: 60000 }).catch(() => null),
    tab.click('button[type="submit"], button[name="login-button"]'),
]);
check('login with synthetic account succeeds', !/\/backend\/site\/login/.test(tab.url()),
    `url=${tab.url()}`);

const body = () => tab.evaluate(() => document.body.innerText.slice(0, 6000));
const denied = async () => /403|forbidden|tidak berhak|not allowed/i.test(await body());

if (EXPECT === 'admin') {
    // Granted routes must open.
    for (const [label, path] of [
        ['dashboard', '/backend/site/index'],
        ['berita', '/backend/berita/index'],
        ['peraturan', '/backend/peraturan/index'],
        ['tipe-dokumen', '/backend/tipe-dokumen/index'],
    ]) {
        const r = await tab.goto(BASE + path, { waitUntil: 'load', timeout: 60000 });
        check(`admin CAN open ${label} (granted)`, status(r) === 200 && !(await denied()), `status=${status(r)}`);
    }

    // Routes owned by pustakawan must be refused to admin.
    for (const [label, path] of [
        ['dokumen list', '/backend/dokumen/index'],
        ['user management', '/backend/user/index'],
        ['frontend config', '/backend/frontend-config/index'],
    ]) {
        const r = await tab.goto(BASE + path, { waitUntil: 'load', timeout: 60000 });
        check(`admin is DENIED ${label} (not granted)`, status(r) === 403, `status=${status(r)}`);
    }

    // VerbFilter: state-changing actions must reject GET.
    for (const [label, path] of [
        ['peraturan delete', '/backend/peraturan/delete?id=1'],
        ['berita delete', '/backend/berita/delete?id=1'],
    ]) {
        const r = await tab.goto(BASE + path, { waitUntil: 'load', timeout: 60000 });
        const s = status(r);
        check(`${label} rejects GET`, s === 405 || s === 400 || s === 403, `status=${s}`);
    }
} else {
    // A user with no role must reach no protected page.
    for (const [label, path] of [
        ['dashboard', '/backend/site/index'],
        ['dokumen', '/backend/dokumen/index'],
        ['berita', '/backend/berita/index'],
    ]) {
        const r = await tab.goto(BASE + path, { waitUntil: 'load', timeout: 60000 });
        const s = status(r);
        check(`role-less user is DENIED ${label}`, s === 403 || /\/backend\/site\/login/.test(tab.url()), `status=${s}`);
    }
}

// --- CSRF ---------------------------------------------------------------
const csrf = await tab.evaluate(async (base) => {
    const b = new URLSearchParams();
    b.set('LoginForm[username]', 'x');
    b.set('LoginForm[password]', 'y');
    b.set('_csrf-backend', 'forged-token');
    const res = await fetch(base + '/backend/site/login', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: b.toString(),
        redirect: 'manual',
    });
    return res.status;
}, BASE);
check('forged CSRF token rejected', csrf === 400 || csrf === 403, `status=${csrf}`);

// --- Logout -------------------------------------------------------------
// The logout action is POST-only (VerbFilter), so a GET must NOT end the
// session. Verify both halves: GET is refused, POST logs out.
const getLogout = await tab.goto(BASE + '/backend/site/logout', { waitUntil: 'load', timeout: 60000 });
// A user without the /site/logout grant is refused outright (403); a granted
// user gets the VerbFilter answer (405/400) because logout is POST-only.
const getLogoutOk = EXPECT === 'admin'
    ? [405, 400].includes(status(getLogout))
    : status(getLogout) === 403;
check('logout GET is refused', getLogoutOk, `status=${status(getLogout)}`);

const csrfToken = await tab.evaluate(() =>
    document.querySelector('meta[name="csrf-token"]')?.content
    || document.querySelector('input[name="_csrf-backend"]')?.value
    || null);
if (csrfToken) {
    const logoutStatus = await tab.evaluate(async (base) => {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = base + '/backend/site/logout';
        const input = document.createElement('input');
        input.name = '_csrf-backend';
        input.value = document.querySelector('meta[name="csrf-token"]').content;
        form.appendChild(input);
        document.body.appendChild(form);
        form.submit();
        return 'submitted';
    }, BASE).catch(() => 'submitted');
}
await tab.waitForNavigation({ waitUntil: 'load', timeout: 60000 }).catch(() => null);
await tab.goto(BASE + '/backend/site/index', { waitUntil: 'load', timeout: 60000 });
if (EXPECT === 'admin') {
    check('POST logout invalidates session', /\/backend\/site\/login/.test(tab.url()), `url=${tab.url()}`);
} else {
    // A role-less account never had a usable session; the protected page must
    // still refuse it.
    check('role-less session cannot reach dashboard', status(await tab.goto(BASE + '/backend/site/index', { waitUntil: 'load', timeout: 60000 })) === 403,
        `url=${tab.url()}`);
}

// --- Privacy ------------------------------------------------------------
for (const path of ['/dokumen/preview?id=1', '/dokumen/download?id=1']) {
    const r = await tab.goto(BASE + path, { waitUntil: 'load', timeout: 60000 });
    check(`anonymous ${path} denied`, [403, 404, 302].includes(status(r)), `status=${status(r)}`);
}

console.log(`\n== summary (${EXPECT}) ==`);
console.log(`pass=${pass} fail=${fail}`);
await browser.close();
process.exit(fail === 0 ? 0 : 1);
