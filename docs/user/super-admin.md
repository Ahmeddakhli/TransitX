# Super Admin Guide — How to Use TransitX

**دليل مدير المنصة**

For platform operators. You run TransitX itself, not any one transport company.

---

## 1. Signing in

- **URL:** `/admin` (login at `/admin/login`)
- **Method:** email + password
- **Access rule:** your user row must have `is_platform_admin = true`

If a correct password is refused, the flag is missing. It is not a password
problem.

---

## 2. Platform access vs tenant access — the distinction that matters

These are **two different jobs with two different doors**, and the system
keeps them apart on purpose.

| | Platform (`/admin`) | Tenant (`/company`) |
|---|---|---|
| Granted by | `is_platform_admin = true` | Having an **employee record** at a company |
| Scope | Every tenant, in aggregate | Exactly one company |
| Typical work | Onboarding companies, platform reports, translations | Selling tickets, running trips |

**You are refused `/company` by default** — verified, HTTP 403. That is
correct behaviour, not a bug to route around.

The only way to hold both is to be `is_platform_admin` **and** an employee of a
tenant. If you need to see inside a company to support it, that is the
supported path — and it means your access to that company is visible as an
employee record rather than an invisible super-power.

### Where the bypass does exist

`is_platform_admin` **does** bypass the per-role policy checks inside the
company panel. So a platform admin who is also an employee sees everything in
that tenant regardless of role. Know that this is true, and grant the flag
narrowly.

---

## 3. What is on your panel

| Section | What it manages |
|---|---|
| **المستأجرون / Tenants** | The transport companies on the platform |
| **تقارير المنصة / Platform reports** | Cross-tenant reporting |
| **المدفوعات / Payments** | Payment records across the platform |
| **المحافظ / Wallets** | Passenger wallets |
| **الكوبونات / Coupons** | Discount codes |
| **طلبات الحافلات الخاصة / Charter requests** | Private-bus enquiries, with status workflow |
| **الاستفسارات / Inquiries** | Contact-form submissions |
| **مشتركو النشرة / Newsletter subscribers** | Mailing list |
| **مقالات المدونة / Blog posts** | Blog |
| **صفحات الموقع / CMS pages** | Static pages |
| **أقسام الصفحة الرئيسية / Homepage sections** | Homepage composition |
| **الأسئلة الشائعة / FAQs** | FAQ entries |
| **اللغات / Languages**, **الترجمات / Translations** | Localisation, editable from the UI |

### Your dashboard

**Platform Overview** shows tenants, trips today, bookings today and revenue
today across all tenants, plus a **per-tenant performance table** over the last
30 days.

Both widgets are covered by tests that assert their query count **does not grow
with the number of tenants** — they are aggregates, not per-tenant loops. That
regression is pinned deliberately.

> Cosmetic gap: several widget titles on this dashboard are still English
> ("Platform Overview (all tenants)", "Trips Today") while the navigation is
> Arabic. Recorded in the audit.

---

## 4. Onboarding a transport company

Provisioning a tenant creates the company, its first branch, its admin user,
and its per-tenant role set in one action.

Roles are **per-tenant**: a "Company Admin" exists separately inside each
company. `Super Admin` is the only platform-global role, and platform access is
actually driven by the `is_platform_admin` flag rather than by that role.

After provisioning, tell the new Company Admin the rule that catches everyone:
**a person needs an employee record to get into the panel at all** — the role
only decides what they see once inside.

---

## 5. Reporting across tenants

**Platform reports** aggregate across companies. Tenant isolation is
deliberately lifted here and restored afterwards; this is the one place that
happens, and it is covered by tests.

The **UTC "today"** caveat applies to platform figures exactly as it does to
tenant figures — see the [Tenant Owner Guide](tenant-owner.md#4-reading-your-numbers-honestly).

---

## 6. Localisation

**Languages** and **Translations** are editable from the panel, and translations
are loaded from the database. You can correct a string in production without a
deploy.

A `translations:scan` command finds untranslated strings, and a test
(`NoHardcodedTextTest`) fails the build if a Blade view ships a user-facing
string that is not wrapped for translation. Arabic is not an afterthought here —
the test suite itself runs in Arabic.

---

## 7. Monitoring and day-to-day operations

See the [Operations Runbook](operations-runbook.md). The essentials:

- **Horizon** at `/horizon` for queues — access is gated by an email
  allow-list in `HorizonServiceProvider`. **That list is currently empty**, so
  outside `local` the gate denies *everyone*, you included. Add your operators'
  addresses before launch or the queue dashboard is unreachable in production.
- **Failed jobs** — check daily.
- **Scheduler** — must be running, or seat holds and expired pay-later
  bookings are never cleaned up and seats stay blocked.

---

## 8. What you should know before launch

These are platform-level facts, not company-level ones, and they are yours.

**Resolved in the remediation phase:**

- The production database image now ships **PostGIS**, so proximity search
  works. An existing cluster still needs `CREATE EXTENSION postgis;` run once —
  see [operations/postgis.md](../operations/postgis.md).
- A **Reverb** container now exists, so live position broadcasts have somewhere
  to go — [operations/reverb.md](../operations/reverb.md).
- **Live tracking is no longer anonymous.** A trip id is not a credential.
- **Horizon** is reachable by platform admins again; the allow-list was empty
  and denied everyone — [operations/horizon.md](../operations/horizon.md).

**Still yours to close:**

- **Map providers.** `php artisan maps:verify` now fails a production deploy
  that still points at the public demo servers, but it cannot choose a provider
  for you — [operations/maps.md](../operations/maps.md).
- **Payments.** Card payment is implemented and tested, but **no card has been
  charged in any environment**. One real sandbox transaction and one refund per
  enabled provider, before launch.
- **SMS.** Without it, OTP login does not work at all.
- **CI has never run** — the branch has no git remote.
- **A restore drill** has not been rehearsed.

Each of these is documented with evidence in
[REMEDIATION-2026-09-19.md](../REMEDIATION-2026-09-19.md).

---

## Platform commission and live operations (added 2026-10-08)

- **Rate per company** — Tenants → edit → *Platform fee type*: a percentage of
  each ticket (stored as basis points, 250 = 2.5%) or a fixed amount per
  passenger (stored in piastres). Default 0 for every company.
- **Frozen per ticket** — the fee is computed when a booking is created and
  stored on `bookings.platform_fee`; changing a rate never rewrites past sales.
  Never more than the ticket total.
- **Report** — *Platform Commission* (`/admin/platform-commission`): per company,
  passengers, ticket revenue and fee due for a date range (operator's local
  day), counting confirmed / boarded / completed bookings; CSV export.
- **Live map** — *Live Operations* (`/admin/live-operations`): every company's
  active buses with their last GPS fix, refreshed every 10 seconds, each with a
  link to the full tracking page.

