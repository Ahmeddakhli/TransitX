/**
 * WCAG 2.2 AA contrast audit against the running site.
 *
 * Computes the real contrast of every rendered text node from the *computed*
 * styles, which is the only way to catch the failures that matter: a token is
 * fine in isolation and fails once it lands on a particular ground. White on
 * the brand warning (#F59E0B) is 2.15:1 no matter how correct the token is.
 *
 *   node tests/a11y/contrast-audit.js [baseUrl]
 */
import { chromium } from '@playwright/test';

const BASE = process.argv[2] || 'http://127.0.0.1:8000';
const PATHS = [
    '/ar', '/ar/booking', '/ar/faqs', '/ar/contact', '/ar/blog',
    '/ar/private-bus', '/ar/ticket/lookup', '/ar/login', '/ar/register',
    '/en', '/en/booking', '/en/contact',
];

const AUDIT = () => {
    const parse = (s) => { const m = s.match(/[\d.]+/g); return m ? m.slice(0, 3).map(Number) : null; };
    const lum = ([r, g, b]) => {
        const f = (c) => { c /= 255; return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4); };
        return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b);
    };
    const ratio = (a, b) => {
        const la = lum(a), lb = lum(b);
        return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
    };
    // Walk to the first ancestor that actually paints. A gradient paints via
    // background-image, so backgroundColor alone reports "transparent" and the
    // walk would wrongly land on the white page behind it.
    const effBg = (el) => {
        let n = el;
        while (n && n !== document.documentElement) {
            const cs = getComputedStyle(n);
            if (cs.backgroundImage && cs.backgroundImage !== 'none') {
                const c = cs.backgroundImage.match(/rgba?\([^)]+\)/);
                if (c) return parse(c[0]);
            }
            const p = parse(cs.backgroundColor);
            if (p && !/rgba\(0, 0, 0, 0\)|transparent/.test(cs.backgroundColor)) return p;
            n = n.parentElement;
        }
        return [255, 255, 255];
    };

    const fails = [];
    for (const el of document.querySelectorAll('body *')) {
        // The debug bar is a dev tool, not part of the product.
        if (el.closest('.phpdebugbar, #phpdebugbar, .phpdebugbar-openhandler')) continue;

        const text = [...el.childNodes]
            .filter((n) => n.nodeType === 3 && n.textContent.trim())
            .map((n) => n.textContent.trim())
            .join(' ');
        if (!text) continue;

        const cs = getComputedStyle(el);
        if (cs.display === 'none' || cs.visibility === 'hidden' || parseFloat(cs.opacity) === 0) continue;
        if (!el.getClientRects().length) continue;

        const fg = parse(cs.color);
        if (!fg) continue;

        const size = parseFloat(cs.fontSize);
        const large = size >= 24 || (size >= 18.66 && parseInt(cs.fontWeight, 10) >= 700);
        const need = large ? 3 : 4.5;
        const r = ratio(fg, effBg(el));

        if (r < need) {
            fails.push({
                text: text.slice(0, 40),
                ratio: Number(r.toFixed(2)),
                need,
                color: cs.color,
                classes: el.className.toString().slice(0, 70),
            });
        }
    }
    return fails;
};

(async () => {
    const browser = await chromium.launch();
    const page = await browser.newPage();
    let total = 0;

    for (const path of PATHS) {
        const res = await page.goto(BASE + path, { waitUntil: 'networkidle' }).catch(() => null);
        if (!res || !res.ok()) {
            console.log(`${path.padEnd(20)} SKIP (${res ? res.status() : 'unreachable'})`);
            continue;
        }
        const fails = await page.evaluate(AUDIT);
        total += fails.length;
        console.log(`${path.padEnd(20)} ${fails.length === 0 ? 'pass' : fails.length + ' failing'}`);
        for (const f of fails) {
            console.log(`    ${f.ratio}:1 (needs ${f.need}) ${f.color}  "${f.text}"`);
            console.log(`        ${f.classes}`);
        }
    }

    await browser.close();
    console.log(`\n${total} contrast failure(s) across ${PATHS.length} pages`);
    process.exit(total === 0 ? 0 : 1);
})();
