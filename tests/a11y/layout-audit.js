/**
 * Horizontal-overflow audit (WCAG 1.4.10 Reflow, and a plain layout bug).
 *
 * The page body must never scroll horizontally. This is measured rather than
 * eyeballed because the cause is usually invisible at desktop width and the
 * symptom appears somewhere else entirely: the newsletter form's email input
 * kept flex's default `min-width: auto`, refused to shrink inside a narrow
 * footer column, and pushed its Subscribe button 135px past the edge. In RTL
 * that is off the *left* of the page, so the whole document gained a
 * horizontal scrollbar and every reflow it caused was charged to CLS — 0.0726
 * of the homepage's score came from this one input.
 *
 *   node tests/a11y/layout-audit.js [baseUrl]
 */
import { chromium } from '@playwright/test';

const BASE = process.argv[2] || 'http://127.0.0.1:8000';
const PATHS = ['/ar', '/ar/booking', '/ar/faqs', '/ar/contact', '/ar/blog', '/ar/login', '/en', '/en/booking'];
// Desktop, tablet, and the narrowest phone width worth supporting.
const WIDTHS = [1280, 768, 390];

(async () => {
    const browser = await chromium.launch();
    let failures = 0;

    for (const width of WIDTHS) {
        const ctx = await browser.newContext({ viewport: { width, height: 800 } });
        const page = await ctx.newPage();

        for (const path of PATHS) {
            const res = await page.goto(BASE + path, { waitUntil: 'load' }).catch(() => null);
            if (!res || !res.ok()) {
                console.log(`${width}px ${path.padEnd(16)} SKIP`);
                continue;
            }
            // Let Livewire and Alpine settle: an un-cloaked x-show panel is a
            // real overflow source until the moment it is hidden.
            await page.waitForTimeout(800);

            const r = await page.evaluate((vw) => {
                const de = document.documentElement;
                const over = [];
                if (de.scrollWidth > de.clientWidth + 1) {
                    for (const el of document.querySelectorAll('body *')) {
                        if (el.closest('.phpdebugbar, #phpdebugbar')) continue;
                        const cs = getComputedStyle(el);
                        // An element clipped by an ancestor is not what widens
                        // the document, however far its own box extends.
                        let clipped = false;
                        for (let n = el.parentElement; n; n = n.parentElement) {
                            const o = getComputedStyle(n);
                            if (/hidden|clip|auto|scroll/.test(o.overflowX)) { clipped = true; break; }
                        }
                        if (clipped || cs.display === 'none') continue;
                        const b = el.getBoundingClientRect();
                        if (b.width && (b.left < -1 || b.right > vw + 1)) {
                            over.push(`<${el.tagName.toLowerCase()}> ${Math.round(b.left)}..${Math.round(b.right)}  ${el.className.toString().slice(0, 50)}`);
                        }
                    }
                }
                return { scrollWidth: de.scrollWidth, clientWidth: de.clientWidth, over: over.slice(0, 5) };
            }, width);

            const overflow = r.scrollWidth - r.clientWidth;
            if (overflow > 1) {
                failures++;
                console.log(`${width}px ${path.padEnd(16)} OVERFLOW +${overflow}px`);
                for (const o of r.over) console.log(`        ${o}`);
            } else {
                console.log(`${width}px ${path.padEnd(16)} ok`);
            }
        }
        await ctx.close();
    }

    await browser.close();
    console.log(`\n${failures} page/width combination(s) scroll horizontally`);
    process.exit(failures === 0 ? 0 : 1);
})();
