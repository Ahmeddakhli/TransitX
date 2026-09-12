# Translation Audit

Audited **2026-09-12**. Every number below is produced by
`tests/Feature/TranslationParityTest.php`, which scans the source rather than
trusting the language files.

## The finding

**Arabic did not exist.** Not partially — at all.

429 of 431 translation calls in the codebase passed an English literal as the
key (`__('Select Your Seat')`), which Laravel resolves from `lang/<locale>.json`.
Neither `lang/ar.json` nor `lang/en.json` existed. Laravel returns the key when
a translation is missing, and the key *was* the English string, so:

- the Arabic site rendered **entirely in English**
- nothing threw, nothing logged, no test failed
- `lang/ar/` contained two files covering 91 keys — none of which the JSON path
  could ever reach

A page that looks visually complete is not translation complete. That is the
whole reason this is now a test.

## Current state

| Metric | Value |
|---|---|
| Strings referenced in source | **573** |
| Arabic translations | **573** |
| English translations | **573** |
| Missing Arabic | **0** |
| Missing English | **0** |
| Empty translations | **0** |
| Orphaned keys (translated, never used) | **0** |
| Placeholder mismatches | **0** |
| Arabic coverage | **100%** |
| English coverage | **100%** |

Plus the grouped files: `lang/ar/notifications.php`, `lang/ar/website.php` and
their English counterparts, asserted key-for-key in parity.

## Where the strings came from

| Source | Count |
|---|---|
| Public website (Blade + Livewire) | 429 |
| Filament `->label()` calls | 96 |
| Filament navigation / model labels | 54 |
| Dashboard widgets and relation managers | 15 |

Filament was the larger half of the work and the least visible. 139 `->label()`
calls, 11 navigation labels and 4 navigation groups were hardcoded English.
Worse, any resource *without* an explicit label fell back to Filament's
auto-derived English plural — so "Branches", "Companies", "Drivers" appeared in
Arabic mode even after the obvious strings were translated. All 27 resources now
declare translated navigation and model labels.

Static properties cannot call `__()` at class-definition time, so navigation
labels moved to `getNavigationLabel()` / `getModelLabel()` /
`getPluralModelLabel()`.

## Verified in a browser

| Surface | Result |
|---|---|
| `/` (no locale prefix) | `<html lang="ar" dir="rtl">` |
| `/ar` | Arabic content |
| `/en` | English content, `dir="ltr"` |
| Company panel | `dir="rtl"`, title `لوحة التحكم - TransitX` |
| Panel sidebar | **22 items, 0 still in English** |
| Filament framework strings | Arabic (vendor packs present) |

## Arabic quality

Translated by hand, not machine-substituted. The spec's own examples are the
standard applied throughout:

| English | Arabic |
|---|---|
| Search Trips | ابحث عن الرحلات |
| Select Your Seat | اختر مقعدك |
| Passenger Information | بيانات المسافر |
| Booking Confirmed | تم تأكيد الحجز |
| No Trips Found | لم يتم العثور على رحلات |
| Pay and confirm booking | الدفع وتأكيد الحجز |
| Dormant passengers | ركاب غير نشطين |
| Takings by payment method | الإيرادات حسب وسيلة الدفع |

Domain vocabulary is consistent: خط السير for route, المحطة for station,
الرحلة for trip, التذكرة for ticket, المقعد for seat, الشباك for counter.

## What the parity test enforces

Nine checks, all currently passing:

1. `lang/ar.json` exists
2. Every string the source references has an Arabic translation
3. Arabic and English key sets are identical
4. No empty Arabic values — an empty string makes the label *vanish*, which is
   worse than falling back
5. No Arabic entry still identical to its English key
6. Every `:placeholder` survives translation — dropping one prints the literal
   token to a passenger
7. No orphaned keys, so the coverage number cannot be inflated by dead entries
8. Grouped `lang/*/**.php` files in parity
9. Arabic is the shipped default (asserted against `config/app.php` and
   `.env.example`, not a developer's gitignored `.env`)

Check 2 is the one that matters: it scans `app/`, `Modules/` and `resources/`,
so adding `__('Some new string')` **fails the build** until it is translated.

## RTL

Direction is set on `<html>` from the active locale. Filament's Arabic pack
reports `rtl` and the panel flips automatically — verified in a browser.

Logical CSS properties (`margin-inline`, `padding-inline`, `text-align: start`)
are preferred over left/right. Tailwind's RTL support handles the panel and the
public layout.

## Known gaps

Stated rather than glossed over:

- **Business content is not localized.** Route names, station names, blog posts
  and CMS pages have `*_ar` columns on some models (`CmsPage`, `BlogPost`,
  `Faq`, `TaxDefinition`) but not all — `Station.name` and `Route.name` are
  single-language. System UI is 100%; operator-entered content is partial.
- **Vue translations are not wired**, because the Vue booking islands are
  staged rather than built. When they land they must consume the same
  `lang/*.json`, not a separate dictionary.
- **Validation messages** use Laravel's defaults. Filament and the framework
  ship Arabic packs, so they render Arabic, but no custom validation strings
  have been reviewed line by line.
- **SEO metadata** is translated through the same JSON, but no native Arabic
  speaker has reviewed the marketing copy for tone. The translations are
  professional and consistent; they are not a copywriter's pass.
- **Emails and SMS** use `lang/*/notifications.php`, which is in parity but
  covers only the notifications that exist today.

## Regenerating

The audit is the test:

```sh
php artisan test tests/Feature/TranslationParityTest.php
```

A failure names the exact missing strings.
