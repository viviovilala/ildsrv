// WCAG 2.2 AA contrast check on the visible text of the main pages.
// Computes the real rendered foreground/background ratio (walking up for the
// first opaque background) and reports anything below the AA threshold.
import { chromium } from 'playwright';

const BASE = process.argv[2] || 'http://localhost:18080';
const PAGES = ['/', '/dokumen', '/dokumen/view?id=5181', '/berita/index', '/tanya-ai'];

const toRgb = (s) => {
    const m = s.match(/rgba?\(([^)]+)\)/);
    if (!m) return null;
    const p = m[1].split(/[,\s/]+/).filter(Boolean).map(Number);
    return { r: p[0], g: p[1], b: p[2], a: p.length > 3 ? p[3] : 1 };
};
const lum = ({ r, g, b }) => {
    const f = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); };
    return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b);
};
const ratio = (a, b) => {
    const l1 = lum(a), l2 = lum(b);
    return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05);
};
const blend = (fg, bg) => ({
    r: Math.round(fg.r * fg.a + bg.r * (1 - fg.a)),
    g: Math.round(fg.g * fg.a + bg.g * (1 - fg.a)),
    b: Math.round(fg.b * fg.a + bg.b * (1 - fg.a)),
    a: 1,
});

const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
const tab = await ctx.newPage();
let total = 0, failures = 0;
const worst = [];

for (const path of PAGES) {
    await tab.goto(BASE + path, { waitUntil: 'load', timeout: 60000 });
    await tab.waitForTimeout(2000);
    const samples = await tab.evaluate(() => {
        const out = [];
        const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        const seen = new Set();
        let node;
        while ((node = walker.nextNode())) {
            const text = node.textContent.trim();
            if (!text || text.length < 2) continue;
            const el = node.parentElement;
            if (!el || seen.has(el)) continue;
            seen.add(el);
            if (el.closest('script, style, .visually-hidden, .jdih-splash, [aria-hidden="true"]')) continue;
            const cs = getComputedStyle(el);
            if (cs.display === 'none' || cs.visibility === 'hidden' || parseFloat(cs.opacity) === 0) continue;
            const r = el.getBoundingClientRect();
            if (r.width < 2 || r.height < 2) continue;
            // Walk up for the first opaque background.
            let bgEl = el, bg = 'rgba(0, 0, 0, 0)';
            while (bgEl) {
                const b = getComputedStyle(bgEl).backgroundColor;
                if (b && !/rgba\(0, 0, 0, 0\)|transparent/.test(b)) { bg = b; break; }
                bgEl = bgEl.parentElement;
            }
            if (!bgEl) bg = 'rgb(255, 255, 255)';
            out.push({
                text: text.slice(0, 45),
                cls: (typeof el.className === 'string' ? el.className : '').slice(0, 40),
                tag: el.tagName,
                fg: cs.color,
                bg,
                fontSize: parseFloat(cs.fontSize),
                fontWeight: parseInt(cs.fontWeight, 10) || 400,
            });
        }
        return out;
    });

    for (const s of samples) {
        const fgRaw = toRgb(s.fg);
        const bgRaw = toRgb(s.bg);
        if (!fgRaw || !bgRaw) continue;
        const bgOpaque = bgRaw.a < 1 ? blend(bgRaw, { r: 255, g: 255, b: 255, a: 1 }) : bgRaw;
        const fg = fgRaw.a < 1 ? blend(fgRaw, bgOpaque) : fgRaw;
        const cr = ratio(fg, bgOpaque);
        const large = s.fontSize >= 24 || (s.fontSize >= 18.66 && s.fontWeight >= 700);
        const need = large ? 3 : 4.5;
        total++;
        if (cr + 0.05 < need) {
            failures++;
            worst.push({ path, text: s.text, cls: s.cls, tag: s.tag, fg: s.fg, bg: s.bg, cr: cr.toFixed(2), need, fontSize: s.fontSize });
        }
    }
    console.log(`${path}: ${samples.length} text nodes sampled`);
}

console.log(`\n== contrast summary ==`);
console.log(`sampled: ${total}, below AA: ${failures}`);
if (worst.length) {
    console.log('\n== below AA ==');
    const seen = new Set();
    for (const w of worst) {
        const k = w.cls + w.fg + w.bg;
        if (seen.has(k)) continue;
        seen.add(k);
        console.log(`${w.path} <${w.tag}.${w.cls}> "${w.text}" ${w.cr}:1 (need ${w.need}) fg=${w.fg} bg=${w.bg} ${w.fontSize}px`);
    }
}
await browser.close();
process.exit(failures === 0 ? 0 : 1);
