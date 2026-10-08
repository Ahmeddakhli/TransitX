# Tenant Owner Guide — How to Use TransitX

**دليل مالك الشركة / مدير الشركة**

For **Company Admins** and **Branch Managers**. Everything in the
[Tenant Staff Guide](tenant-staff.md) applies to you as well; this covers what
is *additionally* yours.

---

## 1. Your boundary

You are the top of your company and nothing above it. Concretely:

- You see **your company's** data and no other company's.
- You **cannot** reach the platform panel at `/admin`, and a platform
  administrator **cannot** reach your company panel. Verified: a platform admin
  visiting `/company` gets HTTP 403.
- Another company's record opened by URL returns **404** — the system does not
  confirm that it exists.

Isolation is enforced in three independent places: a global query scope on
every tenant-owned model, the resource query used for both lists and URL
binding, and the policy that authorises the individual record. A URL cannot
walk around it.

---

## 2. What only you can do

| Area | Company Admin | Branch Manager |
|---|---|---|
| **Company record** | View + edit | — |
| **Employees** | View, create, edit, delete | View + edit **within their own branch**; cannot create |
| **Settings** | Yes | — |
| **Branches** | View | View |
| Drivers | View + manage | View + manage |
| Vehicles | View + manage | View + manage |
| Vehicle types | View + manage | View |
| Seat layouts | View + manage | — |
| Routes | View + manage | View |
| Stations | View + manage | View |
| Trips | View + manage | View + manage |
| Tax definitions | View + manage | — |
| Sales agents | View + manage | — |
| Analytics / Report builder / Daily counter report | Yes | Yes |
| Counter sales | Yes | Yes |
| Driver performance | Yes | Yes |

Branch Managers are genuinely narrower than Company Admins — notably they
cannot create employees, cannot edit the company record, and cannot open
Settings, seat layouts, taxes or sales agents.

---

## 3. Running the company

### Staff

**الموظفون / Employees** is where people get access. Remember the rule that
catches everyone: **panel access comes from having an employee record**, not
from a role. Giving someone the Dispatcher role without creating their
employee record leaves them locked out entirely.

Do both:
1. Create the **employee** record (this grants entry and sets the branch).
2. Assign the **role** (this decides what they see inside).

### Fleet

Vehicles, vehicle types and seat layouts. A seat layout defines the seat map
passengers pick from, so changing one affects live sale screens.

A command exists to flag **vehicle documents and driver licences expiring
within 30 days** (`fleet:check-expiring-documents`).

> **Not scheduled.** That command is written and tested but is **not** on the
> schedule, so nothing runs it automatically. Until it is scheduled, expiry
> warnings only appear if someone runs it by hand. Recorded in the audit.

### Network

Stations, routes and route stops define what can be sold. Routes carry the
fare rules, including an optional **round-trip discount percentage** that the
website applies automatically to return legs.

### Money

- **Tax definitions** — the tax applied to fares.
- **Sales agents** — commission is held in basis points, and every commission
  is written to an **immutable ledger**. Entries cannot be edited or deleted;
  only their settlement reference may be set. A refund writes a **clawback**
  that nets against the agent's next settlement.
- **Settlements** are approved through a row-locked action, so two people
  approving at once cannot double-pay.

---

## 4. Reading your numbers honestly

Read §4 of the [Tenant Staff Guide](tenant-staff.md#4-reports) first — the
metric definitions and the UTC "today" boundary apply to you too, and they are
the two things most likely to make you mistrust a figure that is actually
correct.

The short version:

- **"Passengers today" means occupied seats**, not distinct people. That is
  still true and still worth saying out loud.
- The reporting day now follows **each user's own timezone**, defaulting to
  **Africa/Cairo**. It was UTC for everyone, which made "today" wrong until
  roughly 03:00 local each morning. Set your timezone on your profile.

Both are pinned by tests so they cannot drift silently.

---

## 5. Reports available to you

| Report | Use |
|---|---|
| **Analytics dashboard** | Trips, bookings, revenue, occupancy |
| **Report builder** | Ad-hoc queries over your company's data |
| **Daily counter report** | Counter reconciliation |
| **Driver performance** | Per-driver output and punctuality |

Exports run in the background.

---

## 6. Things worth knowing before you rely on them

- **Cancelling a trip refunds every booking on it automatically** and notifies
  every passenger. It is not reversible by un-cancelling.
- **Passengers can now cancel their own bookings** — unpaid pay-later at any
  time, paid up to two hours before their pickup stop's departure, refunded to
  their wallet. Inside that window they still have to contact your staff.
- **Live driver positions are not stored.** There is no journey history. If you
  need to know where a bus went yesterday, the system cannot tell you.
- **A tracking link is no longer a credential.** Live tracking now requires a
  signed-in passenger holding a booking on that trip, the assigned driver, your
  operational staff, or a platform administrator. Anyone else gets "not found".
