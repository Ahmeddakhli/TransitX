# TransitX — Testing documentation

| Document | What it is for |
|---|---|
| [`test-matrix.md`](test-matrix.md) | Every meaningful feature, its rules, and — the useful part — what is **not** tested |
| [`full-test-report.md`](full-test-report.md) | The 2026-09-19 QA and security pass: what ran, what broke, what was fixed, exact counts |
| [`traceability-matrix.md`](traceability-matrix.md) | Feature → route → rule → authorization → database → test, ending in a list of features with implementation but no verification |
| [`../security/security-audit.md`](../security/security-audit.md) | The security findings from the same pass, with attack scenarios and evidence |
| [`../production-readiness.md`](../production-readiness.md) | What still blocks a launch |

## Running the suite

```bash
php artisan test                  # canonical — SQLite in memory
vendor/bin/phpstan analyse        # level 8
vendor/bin/pint --test
npx playwright test               # needs a reachable app; the config starts one
```

**Run it on PostgreSQL too.** The suite's default SQLite connection hid a
production-breaking defect (`BUG-002`: a `uuid` column compared against a text
reference is a hard error on PostgreSQL and a silent no-match on SQLite). Nine
spatial tests also *skip* on SQLite and only execute against PostGIS:

```bash
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5434 \
DB_DATABASE=transitx_qa_test DB_USERNAME=transitx DB_PASSWORD=transitx \
  php artisan test
```

See [`../postgis.md`](../postgis.md) for the database setup.

## Writing tests here

Two habits this codebase has learned the hard way:

- **Use two tenants.** Nearly every historical isolation bug survived because
  the fixture provisioned one. `tenantBookingFixture($slug)` in `tests/Pest.php`
  stands up a complete, independently-named booking graph so two can coexist.
- **Assert the business result, not the status code.** The webhook replay bug
  passed every existing test because those tests asserted the payment row. The
  test that caught it asserted the wallet balance.
