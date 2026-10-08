# TransitX — User Documentation

Practical guides for every role that can sign in to TransitX. Each guide
describes **only what the current build actually does**, verified against a
running instance on 2026-09-19. Where a capability is missing, the guide says
so rather than describing an intention.

| Guide | Who it is for |
|---|---|
| [Passenger Guide](passenger.md) | Anyone booking a seat — the public website |
| [Driver Guide](driver.md) | Drivers running trips, on the web driver console |
| [Tenant Staff Guide](tenant-staff.md) | Dispatchers, accountants, counter agents |
| [Tenant Owner Guide](tenant-owner.md) | Company Admins and Branch Managers |
| [Super Admin Guide](super-admin.md) | Platform operators across all tenants |
| [Operations Runbook](operations-runbook.md) | Whoever is on call |

**Arabic HTML guides for end users** are served by the application itself at
`/guides/index.html` (source: `public/guides/`), linked from the website footer
and from the user menu of both panels. They are the versions to hand to
passengers, drivers, staff and operators; these Markdown files are the
engineering reference.

## The three front doors

TransitX is one application with three separate entrances. Which one you use
depends on who you are, and they do **not** share a sign-in.

| Entrance | URL | Who gets in |
|---|---|---|
| Public website | `/{locale}` e.g. `/ar`, `/en` | Everybody, including people with no account |
| Company panel | `/company` | Anyone with an **employee record** at a transport company |
| Platform panel | `/admin` | Only users flagged `is_platform_admin` |

A platform administrator is deliberately **refused** the company panel, and a
company user is refused the platform panel. This is not a bug: they are
different jobs. Verified — a platform admin visiting `/company` receives HTTP
403.

## Language

The product is **Arabic-first**. `/ar` renders right-to-left; `/en` renders
left-to-right. Both panels follow the language of the signed-in user. Switch
with the language link in the header.

Every string on both panels goes through the translator, and
`TranslationParityTest` fails the build if an Arabic entry is missing.
Operator-entered data (route names, plate numbers) shows as typed; station
names show their Arabic name on `/ar` when one is set.

## A note on honesty

If you follow a step in these guides and the screen does not match, the guide
is wrong and should be corrected — not worked around. Every flow described
here was exercised against a live instance; anything that could not be
exercised is labelled explicitly.
