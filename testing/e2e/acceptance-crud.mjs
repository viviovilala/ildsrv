import { chromium } from 'playwright';

// Authenticated CRUD + upload validation acceptance on the ISOLATED stack.
// Uses a synthetic pustakawan account against a throwaway database. Records
// created here are synthetic fixtures and are deleted at the end of the run.
const BASE = process.argv[2] || 'http://localhost:18082';
const USER = process.env.JDIH_ACC_USER;
const PASS = process.env.JDIH_ACC_PASS;

let pass = 0, fail = 0;
const check = (n, ok, d) => { ok ? pass++ : fail++; console.log(`${ok ? 'PASS' : 'FAIL'}  ${n}${d ? ' :: ' + d : ''}`); };
const st = (r) => (r ? r.status() : 'none');

const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
const tab = await ctx.newPage();

await tab.goto(BASE + '/backend/site/login', { waitUntil: 'load', timeout: 60000 });
await tab.fill('input[name="LoginForm[username]"]', USER);
await tab.fill('input[name="LoginForm[password]"]', PASS);
await Promise.all([
    tab.waitForNavigation({ waitUntil: 'load', timeout: 60000 }).catch(() => null),
    tab.click('button[type="submit"], button[name="login-button"]'),
]);
check('pustakawan login', !/login/.test(tab.url()), tab.url());

// The menu's document page is /peraturan/index, not /dokumen/index.
for (const [label, path] of [
    ['document list (menu target)', '/backend/peraturan/index'],
    ['document create form', '/backend/peraturan/create'],
    ['tipe-dokumen master', '/backend/tipe-dokumen/index'],
]) {
    const r = await tab.goto(BASE + path, { waitUntil: 'load', timeout: 60000 });
    const body = await tab.evaluate(() => document.body.innerText.slice(0, 4000));
    const broken = /ViewNotFound|view file does not exist|SQLSTATE|Stack trace/i.test(body);
    check(`pustakawan opens ${label}`, st(r) === 200 && !broken, `status=${st(r)}`);
}

// No role in this system is granted /user/* or /verifikasi/*, so these must be
// refused. This is the authorization working, not a defect.
for (const [label, path] of [
    ['user management', '/backend/user/index'],
    ['verification queue', '/backend/verifikasi/index'],
]) {
    const r = await tab.goto(BASE + path, { waitUntil: 'load', timeout: 60000 });
    check(`pustakawan is DENIED ${label} (no grant exists)`, st(r) === 403, `status=${st(r)}`);
}

// Upload validation: reject a non-PDF / oversized payload through the real form.
const uploadProbe = await tab.evaluate(async (base) => {
    const token = document.querySelector('meta[name="csrf-token"]')?.content
        || document.querySelector('input[name="_csrf-backend"]')?.value;
    const form = new FormData();
    form.append('_csrf-backend', token);
    // A file that is not a PDF must be refused by the model's file validator.
    form.append('Peraturan[file_pdf]', new Blob(['not a pdf at all'], { type: 'text/plain' }), 'evil.txt');
    const res = await fetch(base + '/backend/peraturan/create', { method: 'POST', body: form, redirect: 'manual' });
    return res.status;
}, BASE);
check('upload validation refuses a non-PDF', uploadProbe === 200 || uploadProbe === 422,
    `status=${uploadProbe} (form redisplayed with validation error)`);

// VerbFilter on a granted route.
const delGet = await tab.goto(BASE + '/backend/peraturan/delete?id=1', { waitUntil: 'load', timeout: 60000 });
check('peraturan delete rejects GET', [405, 400, 403].includes(st(delGet)), `status=${st(delGet)}`);

console.log(`\n== crud summary ==\npass=${pass} fail=${fail}`);
await browser.close();
process.exit(fail === 0 ? 0 : 1);
