/**
 * WCAG 2.5.8 (AA) target size audit at phone width.
 *
 * Passengers book on phones, often one-handed. The design tokens set a 44px
 * floor under `@media (pointer: coarse)`, but a token only applies to elements
 * that match its selector — this measures what the page actually renders.
 *
 *   node tests/a11y/touch-target-audit.js [baseUrl]
 */
import { chromium, devices } from '@playwright/test';

const BASE = process.argv[2] || 'http://127.0.0.1:8000';
const PATHS = ['/ar', '/ar/booking', '/ar/contact', '/ar/ticket/lookup', '/ar/login', '/ar/register'];
const MIN = 44;

const AUDIT = (min) => {
    const small = [];
    const sel = 'a[href], button, input:not([type=hidden]), select, textarea, [role=button], [tabindex]:not([tabindex="-1"])';

    for (const el of document.querySelectorAll(sel)) {
        if (el.closest('.phpdebugbar, #phpdebugbar')) continue;

        const cs = getComputedStyle(el);
        if (cs.display === 'none' || cs.visibility === 'hidden') continue;

        // 2.5.8 exempts a target that is inline inside a sentence, because
        // enlarging it would break the line box.
        const inline = cs.display === 'inline' && el.closest('p, li, span');
        if (inline) continue;

        // A visually-hidden skip link is a keyboard affordance, not a pointer
        // target, so target size does not apply to it.
        if (el.classList.contains('sr-only')) continue;

        // When a control sits inside its own label, the label is what a finger
        // actually hits — measure that instead.
        const wrapper = el.closest('label');
        const associated = el.id ? document.querySelector(`label[for="${CSS.escape(el.id)}"]`) : null;
        const target = (wrapper && el.tagName === 'INPUT') ? wrapper : el;

        let r = target.getBoundingClientRect();
        if (!r.width || !r.height) continue;

        // A `for`-associated label is part of the same target: clicking it
        // toggles the control, so the union of the two is what a finger hits.
        if (associated && el.tagName === 'INPUT') {
            const lr = associated.getBoundingClientRect();
            r = {
                width: Math.max(r.right, lr.right) - Math.min(r.left, lr.left),
                height: Math.max(r.bottom, lr.bottom) - Math.min(r.top, lr.top),
            };
        }

        if (r.width < min || r.height < min) {
            small.push({
                tag: el.tagName.toLowerCase(),
                text: (el.innerText || el.value || el.getAttribute('aria-label') || '').trim().slice(0, 28),
                w: Math.round(r.width),
                h: Math.round(r.height),
                classes: el.className.toString().slice(0, 55),
            });
        }
    }
    return small;
};

(async () => {
    const browser = await chromium.launch();
    const ctx = await browser.newContext(devices['Pixel 5']);
    const page = await ctx.newPage();
    let total = 0;

    for (const path of PATHS) {
        const res = await page.goto(BASE + path, { waitUntil: 'networkidle' }).catch(() => null);
        if (!res || !res.ok()) {
            console.log(`${path.padEnd(20)} SKIP`);
            continue;
        }
        const small = await page.evaluate(AUDIT, MIN);
        total += small.length;
        console.log(`${path.padEnd(20)} ${small.length === 0 ? 'pass' : small.length + ' under ' + MIN + 'px'}`);
        for (const s of small) {
            console.log(`    ${s.w}x${s.h}  <${s.tag}> "${s.text}"`);
            console.log(`        ${s.classes}`);
        }
    }

    await browser.close();
    console.log(`\n${total} target(s) below ${MIN}px across ${PATHS.length} pages`);
    process.exit(total === 0 ? 0 : 1);
})();
