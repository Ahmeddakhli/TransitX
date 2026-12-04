# TransitX UI/UX

Last updated **2026-09-12**. Every number below was measured against the
running application, not estimated. The commands that produce them are named at
the end of each section.

---

## 1. Design philosophy

Three rules, in priority order.

**The passenger is on a phone, in a hurry, and may be standing.** Booking a bus
seat is not browsing. The funnel is search → seat → checkout → ticket, and every
screen in it is judged on how fast someone can finish it one-handed. That is
why touch targets are 44px and why the seat map keeps a sticky summary.

**Arabic is the language, not a translation of one.** Default locale `ar`,
`dir="rtl"`, Arabic typeface leading the stack, day-first dates. English is
fully supported and is the fallback, so a gap degrades to readable text rather
than printing a raw key at a customer.

**Nothing ships on assertion.** Colour contrast, target size and layout
overflow are all measured by scripts in `tests/a11y/` that read computed styles
from the running site, because every defect found in this area was invisible to
review: a token that is correct in isolation fails on a particular ground, and
a 44px rule only applies to the elements its selector actually reaches.

---

## 2. Brand colors

Indigo/Violet. Deliberately not FlixBus green, GoBus orange or RedBus red —
TransitX should not be mistaken for a competitor.

| Role | Value | Token |
|---|---|---|
| Brand | `#6D5EF7` | `--color-brand`, `--color-primary-600` |
| Brand (hover/active) | `#5146D8` | `--color-brand-hover`, `--color-primary-700` |
| Brand (tint) | `#EEECFE` | `--color-brand-soft` |
| Navy | `#0F172A` | `--color-navy`, `--color-text` |
| Page background | `#F8FAFC` | `--color-background` |
| Surface | `#FFFFFF` | `--color-surface` |
| Muted text | `#64748B` | `--color-text-muted` |
| Border | `#E2E8F0` | `--color-border` |
| Success | `#16A34A` | `--color-success` |
| Warning | `#F59E0B` | `--color-warning` |
| Danger | `#DC2626` | `--color-danger` |
| Info | `#0EA5E9` | `--color-info` |

### What measurement changed

The palette above is the specified one and is unchanged. What measurement
changed is *how it may be used*:

| Pairing | Ratio | Verdict |
|---|---|---|
| white on `#F59E0B` (warning) | **2.15:1** | fails AA — never use |
| white on `#0EA5E9` (info) | **2.77:1** | fails AA — never use |
| white on `#16A34A` (success) | **3.30:1** | fails AA at body size |
| `#6D5EF7` as *text* on `#F8FAFC` | **4.37:1** | fails AA by 0.13 |
| navy on `#F59E0B` | 8.31:1 | use this |
| navy on `#0EA5E9` | 6.44:1 | use this |
| `#5146D8` as text on `#F8FAFC` | 6.24:1 | use this |
| white on `#6D5EF7` | 4.57:1 | fine |
| navy on `#F8FAFC` | 17.06:1 | fine |

So the rules that fall out of the numbers, rather than out of taste:

- **Warning and info fills carry navy text.** White on either fails.
- **Success and danger fills carry white text**, and success fills that carry
  text use `--color-success-strong` (`#15803D`, white at 5.02:1).
- **Coloured text on a light ground uses the `-strong` tone**, never the fill
  tone. Every `-strong` tone clears 4.5:1 on both `#FFFFFF` and `#F8FAFC`.
- **Brand text uses `#5146D8`**; `#6D5EF7` stays for fills.

Three colours exist only because measurement demanded them:

| Token | Value | Why |
|---|---|---|
| `--color-border-strong` | `#8492A6` | `#E2E8F0` is 1.18:1 against the page. Fine for a divider, far below the 3:1 WCAG 1.4.11 requires of a line that is the only thing marking an input's edge. |
| `--color-text-inverse-muted` | `#CBD5E1` | `#64748B` on a near-black CTA panel is **1.72:1**. Secondary text on dark grounds cannot come from `text-muted`. |
| `--color-category-a/b` | `#2563EB` / `#DB2777` | Passenger gender on the seat map is a *category*, not a status. Reusing danger for one and brand for the other would say "female is an error". |

Run: `node tests/a11y/contrast-audit.js`

---

## 3. Design tokens

One file — `resources/css/design-tokens.css` — is the single source of truth,
consumed through Tailwind 4's `@theme`, which turns each `--color-*` into a
real utility. Components reference `bg-brand`, never `#6D5EF7`.

Beyond colour:

| Group | Tokens |
|---|---|
| Radius | `--radius-sm` `.375rem` → `--radius-xl` `1rem` |
| Elevation | `--shadow-card`, `--shadow-raised`, `--shadow-overlay` |
| Motion | `--duration-fast` 150ms, `--duration-base` 200ms, `--duration-slow` 250ms |

150–250ms is chosen, not arbitrary: fast enough to feel immediate, slow enough
to read as a transition rather than a jump.

The file also carries behaviour that belongs to the system rather than to any
component: `:focus-visible` outlines, the 44px coarse-pointer floor,
`prefers-reduced-motion`, and `[x-cloak] { display: none }`.

### The gap this closed

The tokens existed and **nothing consumed them**. Two separate failures:

1. **`primary-*` was never defined for the real build.** 295 utility uses
   across 14 public views referenced a `primary-*` scale that existed only in
   the Tailwind Play CDN fallback inside the layout. Tailwind emits no rule for
   a colour it does not know and reports nothing, so `bg-primary-600` buttons
   rendered with **no background** and `text-primary-600` links inherited the
   body colour and stopped looking like links. Confirmed in a browser:
   `text-primary-600` computed to `rgb(15, 23, 42)`.

2. **~450 raw palette utilities** (blue, sky, orange, purple, green, amber,
   red) stood in for roles the tokens already named — the same "accent" showing
   up as four different hues depending on which view you opened.

1,231 utilities now resolve through tokens, migrated by an explicit role map
rather than a heuristic. Gender colouring was excluded by name.

Verification that matters here: after `php artisan view:clear && npm run
build`, **every class used in a public view resolves to real CSS**. That check
is what found the `primary-*` gap, because the classes had been surviving only
via `@source '../../storage/framework/views/*.php'` — the compiled-view cache —
which is empty on a fresh deploy.

---

## 4. Typography

```
--font-sans: 'IBM Plex Sans Arabic', 'Inter', ui-sans-serif, system-ui, …
```

Arabic leads the stack because Arabic is the primary language. Inter carries
Latin text and numerals.

Both are served by Bunny with `unicode-range` subsets, so an Arabic reader
never downloads the Latin faces and an English reader never downloads the
Arabic ones.

**The font was named and never delivered.** Before this pass the token stack
listed IBM Plex Sans Arabic and no stylesheet loaded it, so the Arabic site
rendered in whatever the operating system happened to have. Confirmed fixed via
`document.fonts`: eight faces load, all `status: "loaded"`.

The three Arabic weights the first screen uses (400, 600, 700) are `preload`ed
as font files, not merely as a stylesheet — see §15 for the CLS measurement
that forced this.

---

## 5. Public website

Blade + Tailwind, server-rendered, with Livewire where a screen is interactive
and Alpine for purely local UI state. No SPA: marketing and content pages live
or die on SEO and first paint, and server-rendered HTML gets both for free.

| Page | Route | Component |
|---|---|---|
| Home | `/{locale}` | `HomePage` |
| Trip search | `/{locale}/booking` | `BookingSearch` |
| Seat selection | `/{locale}/booking/seats/{trip}` | `SeatSelection` |
| Checkout | `/{locale}/booking/checkout/{trip}` | `Checkout` |
| Confirmation / e-ticket | `/{locale}/booking/confirmation/{id}?token=...` (30-day guest capability) | `BookingConfirmation` |
| Ticket lookup | `/{locale}/ticket/lookup` | `TicketLookup` |
| Trip tracking | `/{locale}/tracking/{trip}` | `TripTracking` |
| Blog, FAQ, contact, private bus, CMS pages | various | 6 components |
| Account: profile, wallet, trips, loyalty | various | 5 components |
| Driver console | `/{locale}/driver`, `/driver/trips/{id}/live` | 2 components |

23 Livewire components, 37 Blade views.

**26 dead scaffold views were removed** — each module's generated
`index.blade.php` and `layouts/master.blade.php`, plus Laravel's stock
`welcome.blade.php`. None was routed, all contained hardcoded English, and one
carried an orange CTA that contradicted the design system. CSS fell from
78.50 kB to 64.40 kB as a direct result.

---

## 6. Booking UX

The funnel is four steps and each one holds exactly one decision:

```
search  →  seat  →  checkout  →  ticket
 where      which     how to       proof
 & when     seat      pay
```

**The server decides, the page displays.** The checkout page *quotes* a price;
`CreateBookingAction` *recomputes* it, and a test pins the quote to the amount
actually charged. The seat map *shows* availability; `SeatAvailabilityService`
*decides* it, inside a transaction under a row lock. No business rule is
duplicated in JavaScript.

**The funnel had no reservation step at all.** `CreateHoldAction` existed —
model, migration, partial unique index, row-locked overlap check, its own
tests, and an expiry job running every minute — and had **no caller anywhere in
the application**. `seat_holds` was permanently empty. A passenger picked a seat
shown as free, spent two minutes on the form, and was rejected at the end
because somebody else finished first.

Reaching checkout now reserves every selected seat for ten minutes, and the
page shows a live countdown rather than a vague reassurance. If a seat is
already held, the passenger is sent back to the seat map with a clear message,
where another seat can actually be picked — instead of into a dead end at the
payment step. A partial reservation is rolled back, because holding two seats
of a three-seat selection helps nobody and blocks them for ten minutes.

---

## 7. Seat selection

A grid of seats with entrance, door and steering-wheel markers so the layout
maps to the physical bus rather than to an abstract matrix. Selected seats
appear in a running list that can be removed individually.

Gender is shown with **both** a ♂/♀ glyph and a colour, so colour is never the
sole carrier of the information (WCAG 1.4.1). The two tones are their own
category tokens for the reason given in §2.

Concurrency is the part that actually matters here, and it is proven rather
than assumed: `tests/Concurrency/run-race.sh` launches N real OS processes that
all try to book the same seat on the same segment at the same instant against
PostgreSQL. At 20, 50 and 100 concurrent processes the result was identical —
**exactly 1 booked, 0 errors, 0 deadlocks, 1 row in the database**.

A single-process PHPUnit test cannot prove this: calling the action twice in
one request proves the overlap check works and proves nothing about contention.

---

## 8. Checkout

Trip summary, passenger details, promo code, payment method, confirm. One
page, no wizard — at four fields a wizard costs more in navigation than it
saves in perceived simplicity.

Payment methods are filtered to those that actually settle; a test
(`checkout only accepts payment methods that are actually settled`) pins that,
because offering a method that cannot complete is worse than not offering it.

**This page was the largest single defect found in this pass.** It was entirely
hardcoded English — an Arabic passenger reached the payment step and the page
switched languages. See §13.

---

## 9. Dashboard

Filament, one panel per audience:

| Panel | Path | Audience |
|---|---|---|
| Platform | `/admin` | TransitX staff, cross-tenant |
| Company | `/company/{tenant}` | Bus operator staff |

The company dashboard opens on today: trips, tickets, takings, passengers;
monthly ticket and revenue trend; and takings split by payment method. Those
are the four numbers an operator checks first, so they are the four that load
first.

Both panels now use the brand indigo. The platform panel was Amber, which read
as a permanent warning state and collided with the warning colour itself; the
panels are distinguished by path and brand name, not by a clashing hue.

---

## 10. Filament

**Filament is not being replaced.** 27 resources and 9 custom pages of dense
CRUD, filtering and reporting, used by staff who are logged in, at a desk,
every day. Rebuilding that in Vue would cost months and buy nothing a
dispatcher would notice.

What it does get:

- the brand palette (`Color::hex('#6D5EF7')`) and the brand typeface, via
  `BunnyFontProvider`
- translated navigation, model and plural labels on all 27 resources — Filament
  auto-derives an *English* plural for any resource that does not declare one,
  so "Branches" and "Companies" appeared in Arabic mode until every resource
  declared its own
- RTL, which Filament's Arabic pack flips automatically

The Tickets screen deliberately has **no Create or Edit form**. A Filament form
would let an operator move a booking to "confirmed" without the wallet debit,
seat reservation or `BookingConfirmed` event ever happening. Every state change
goes through an Action.

---

## 11. Mobile

Targets are measured at Pixel 5 width, not assumed:

| | Before | After |
|---|---|---|
| Targets under 44px across 6 pages | **51** | **0** |

The rule in the tokens only reached `button`, `a[role=button]` and
`input[type=submit]`, so form fields rendered at 42px and footer links at 16px
tall. It now covers form controls, standalone links in `nav`/`footer`, links
laid out as boxes, and the wordmark.

Checkboxes and radios keep the 24×24 floor WCAG 2.5.8 sets for a control inside
a larger target, and their **label** carries the 44px — because clicking the
label is what toggles the control, so the label is the real target. The
auditor measures the union of control and label for the same reason.

Horizontal overflow is checked at 1280 / 768 / 390px across 8 pages: **0
overflowing combinations**. It was not always so — see §15.

Run: `node tests/a11y/touch-target-audit.js`, `node tests/a11y/layout-audit.js`

---

## 12. RTL / LTR

Direction is set on `<html>` from the active locale — `rtl` for Arabic, `ltr`
for English — and everything downstream follows from logical CSS properties
(`margin-inline`, `padding-inline`, `text-align: start`) rather than
left/right. `.tx-stack` and `.tx-inline` exist so spacing is expressed
logically by default.

RTL is where several bugs actually surfaced, which is what happens when it is
the default rather than an afterthought:

- The newsletter input kept flex's default `min-width: auto`, refused to shrink
  inside the narrow footer column, and pushed its button **135px past the
  edge** — in RTL that is off the *left* of the page, so the whole document
  gained a horizontal scrollbar.
- Month-first dates (`يوليو 15، 2026`) read as broken Arabic. Every
  human-facing date moved to day-first, which reads correctly in both
  languages.

---

## 13. Arabic-first language system

| Metric | Value |
|---|---|
| Strings referenced in source | **717** |
| Arabic translations | **717** (100%) |
| English translations | **717** (100%) |
| Missing / empty / orphaned | **0** |
| Placeholder mismatches | **0** |

Two tests guard this from opposite directions, and both are necessary:

**`TranslationParityTest`** scans the source for `__()` calls and fails if any
referenced string lacks an Arabic translation. Nine checks, including that no
Arabic value equals its English key and that every `:placeholder` survives
translation.

**`NoHardcodedTextTest`** reads the *markup* and fails on English prose in a
text node or a user-visible attribute.

The second exists because the first reported 100% coverage while the Arabic
checkout page rendered in English. Both statements were true: 100% of the
strings wrapped in `__()` were translated, and **270 literals across 18 views
had never been wrapped at all** — the checkout page, the seat map, the
e-ticket, the contact form and the generated invoice among them. A test that
scans for `__()` calls cannot see a string that never became one.

Two more classes of untranslatable text were found and fixed:

- **12 page titles were PHP attributes.** `#[Title('Checkout')]` takes a
  compile-time constant, so `#[Title(__('...'))]` is not legal syntax and the
  parity test could never have seen them. Seven of the twelve read
  **"Bus365 - …"** — the reference product's name, in the browser tab, the SEO
  title and every social share card. All moved to Livewire's per-request
  `->title(__('...'))` macro. `BrandIntegrityTest` pins both halves, stripping
  PHP comments first so the provenance notes citing BUS365 are kept.
- **15 date formats.** `->format('M d, Y')` never consults a locale, so the
  Arabic site printed "Jul 15, 2026". Now `->translatedFormat('d M Y')`.

Proper nouns — Facebook, WhatsApp, Visa, App Store, and "English" in the
language switcher — are deliberately *not* translated, and both tests know it.
Egyptian payment brands are: فوري، أمان، خالص، ممكن، سهل.

### Known gap: business content

A browser sweep of 9 Arabic routes finds no English left in system UI. What
remains is **operator-entered content**: station names (`Station.name` is
single-language), route names, blog posts, FAQ text and vehicle class names.
`CmsPage`, `BlogPost`, `Faq` and `TaxDefinition` have `*_ar` columns; `Station`
and `Route` do not. System UI is 100%; operator content is partial.

---

## 14. Accessibility

Target: **WCAG 2.2 AA**.

| Criterion | Status | Evidence |
|---|---|---|
| 1.4.3 Contrast (minimum) | pass | 0 failures across 12 pages, measured |
| 1.4.10 Reflow | pass | 0 horizontal overflow, 3 widths × 8 pages |
| 1.4.11 Non-text contrast | pass | `--color-border-strong` at 3.16:1 on input edges |
| 1.4.1 Use of colour | pass | gender carries a ♂/♀ glyph alongside colour |
| 2.4.1 Bypass blocks | pass | skip link → focusable `<main id="main-content">` |
| 2.5.8 Target size | pass | 0 targets under 44px, measured at Pixel 5 |
| 2.4.7 Focus visible | pass | `:focus-visible` outline, never removed |
| 3.3.2 Labels or instructions | pass | every control labelled; see below |
| 2.3.3 Animation from interactions | pass | `prefers-reduced-motion` honoured |
| 1.3.1 Info and relationships | partial | landmarks and labels correct; heading order not yet audited page by page |
| 4.1.2 Name, role, value | partial | Alpine dropdowns lack `aria-expanded` |

Found and fixed in this pass:

- the newsletter email field had a **placeholder and no label at all**
- two status fills carried white text at 2.15:1 and 2.77:1
- `text-muted` on the dark CTA sections measured **1.72:1** — and that one was
  a regression introduced by this very migration, caught by the auditor rather
  than by review, which is the argument for having the auditor

Still open, stated rather than glossed: no screen-reader pass with NVDA or
VoiceOver has been done; `aria-expanded` is missing on the Alpine dropdowns;
heading order has not been audited page by page; and Filament's own generated
markup has not been audited independently of its upstream claims.

---

## 15. Performance

Measured against the running application with the debug bar disabled
(`DEBUGBAR_ENABLED=false APP_DEBUG=false`). **This is `artisan serve` —
single-threaded PHP, no OPcache, no Octane, no CDN, on localhost.** Treat TTFB
as a lower bound and the vitals as representative of the front end only.

| Path | TTFB | FCP | LCP | CLS |
|---|---|---|---|---|
| `/ar` | 149ms | 432ms | 432ms | **0.0033** |
| `/ar/booking` | 165ms | 472ms | 472ms | 0.0025 |
| `/ar/faqs` | 157ms | 500ms | 500ms | 0.0006 |
| `/ar/blog` | 143ms | 444ms | 444ms | 0.0049 |
| `/ar/contact` | 138ms | 428ms | 428ms | 0.0004 |
| `/en` | 164ms | 468ms | 468ms | 0.0130 |

Budgets: LCP < 2500ms, CLS < 0.1. Both met with wide margin.

### Bundle

| Asset | Size | gzip |
|---|---|---|
| `app.css` (public site) | 89.6 kB | 14.7 kB |
| `app.js` | 45.1 kB | 17.8 kB |
| `theme.css` (Filament panels only) | 599.7 kB | 63.5 kB |

5 requests and ~400 kB on a cold public page load, one third-party origin
(`fonts.bunny.net`). **No Vue is shipped** — there is no `.vue` file in the
project, so no framework cost is paid on pages that would not use it.

### The CLS investigation

The homepage started at **0.0871** and the obvious explanation was wrong twice:

1. *Font swap?* Made the font stylesheet render-blocking instead of deferred.
   CLS: 0.0790 → **0.0800**. No change, and FCP got 70ms worse.
2. *Font files arriving late?* Preloaded the three Arabic faces the first
   screen uses. CLS: **0.0871**. Still no change.
3. *Un-cloaked Alpine panels?* Added `x-cloak` to the two header dropdowns and
   the `[x-cloak]` rule. CLS: 0.0871 → **0.0726**. Real, but not the cause —
   those dropdowns only render for signed-in users.
4. The shift report showed the content box widening **1163px → 1280px** and
   elements moving 117px sideways. That is not a scrollbar. It was the
   newsletter input described in §12 pushing the document 135px wide: every
   reflow it caused was charged to CLS. Fixing `min-w-0` took the homepage to
   **0.0033**.

The `x-cloak` fix was kept — it is correct regardless — and `layout-audit.js`
now exists so a horizontal overflow fails the build rather than quietly
costing CLS.

### Backend

Database indexing, query counts and the 100k/1M-row benchmarks are in
[`performance.md`](performance.md), which is the authority for anything behind
the HTTP boundary.

Run: the CWV numbers come from a Playwright script against
`http://127.0.0.1:8001` with the debug bar off; the audits are the three
scripts in `tests/a11y/`, all of which run in CI after the Playwright job.

---

## 16. Component architecture

| Layer | Count | Technology |
|---|---|---|
| Public pages | 23 | Livewire + Blade |
| Blade views | 37 | Blade + Tailwind |
| Filament resources | 27 | Filament 5 |
| Custom Filament pages | 9 | Blade inside Filament |
| Dashboard widgets | 5 | Filament widgets |
| Vue islands | **0** | staged, see below |

Three front-end approaches, each matched to what its surface is for:

- **Blade** for marketing and content — SEO and first paint, almost no JS.
- **Filament** for staff CRUD — forms, tables, filters, policies.
- **Livewire** for the booking funnel — server-rendered interactivity without
  a client-side state layer to keep in sync with the server's truth.

**Vue islands are staged, not shipped.** The architecture supports them and the
seat map is the intended first island: a seat map genuinely benefits from
instant selection feedback and a sticky mobile summary. But the funnel
currently runs on Livewire, works, and is covered by tests including the
100-process concurrency proof — and rewriting a tested revenue path without
evidence is the expensive way to find out it was fine. When the island lands it
must consume the same `lang/*.json`, not a separate dictionary.

This is recorded here as *not done* rather than described as if it were.

---

## 17. Remaining UX issues

Open, in rough priority order.

**1. Operator-entered content is not bilingual.** `Station.name` and
`Route.name` are single-language, so an Arabic passenger sees "Turgoman
Station" and "Sidi Gaber". The `*_ar` column pattern already used on `CmsPage`,
`BlogPost` and `Faq` should extend to them. This is the most visible remaining
gap to an Arabic user.

**2. `aria-expanded` is missing on the Alpine dropdowns.** A screen reader
cannot tell whether the account menu is open. Small fix, real impact.

**3. No screen-reader pass has been done.** The automated criteria pass; NVDA
and VoiceOver have not been run. Automated checks cover roughly a third of WCAG
and cannot judge whether a label is *useful*.

**4. Heading order has not been audited page by page.** Every page has exactly
one `<h1>`; whether levels descend without skipping has not been verified.

**5. The Tailwind Play CDN fallback is still in the layout.** It only triggers
when `public/build/manifest.json` is missing, which in production means a
broken deploy — but the CDN is explicitly not for production. Its palette and
font stack are now aligned with the real ones so a missing build degrades in
identity rather than out of it; the right answer is still to fail loudly
instead.

**6. Vue booking islands** — §16.

**7. Empty and error states are inconsistent.** Some screens have a designed
empty state ("لا توجد رحلات نشطة في الوقت الحالي"), others render an empty
container. Not a defect; not finished either.

**8. No dark mode on the public site.** Filament panels inherit theirs from
Filament. The tokens are structured so a dark palette is a second `:root`
block, but no dark values are defined and nothing has been designed for it.

---

## Reproducing everything in this document

```sh
# Serve without the debug bar, which is worth ~78 kB of inline script
DEBUGBAR_ENABLED=false APP_DEBUG=false php artisan serve --port=8001

node tests/a11y/contrast-audit.js      http://127.0.0.1:8001
node tests/a11y/touch-target-audit.js  http://127.0.0.1:8001
node tests/a11y/layout-audit.js        http://127.0.0.1:8001

php artisan test tests/Feature/TranslationParityTest.php \
                 tests/Feature/NoHardcodedTextTest.php \
                 tests/Feature/BrandIntegrityTest.php

npm run build          # bundle sizes
npx playwright test    # 37 browser tests
```
