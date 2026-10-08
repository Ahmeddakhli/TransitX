# Tenant Staff Guide — How to Use TransitX

**دليل موظفي الشركة**

For **Dispatchers**, **Accountants** and counter agents working inside one
transport company. Branch Managers and Company Admins should read the
[Tenant Owner Guide](tenant-owner.md), which is a superset of this one.

---

## 1. Signing in

- **URL:** `/company` → you are redirected to your company, e.g.
  `/company/demo-transport-co`
- **Method:** email + password

### Why you might be refused

Panel access is granted by **having an employee record at a company** — not by
your role. A user with a Dispatcher role but no employee record **cannot get
in at all**. If you are refused with a correct password, ask your Company Admin
to check your employee record exists.

*(The seeded demo `agent1@transitx.test` account used to have this exact
problem. Fixed 2026-10-08: `DemoDataSeeder` now gives it an employee record.)*

---

## 2. What you can see — the real matrix

Everything in the panel is **default-deny**: a screen shows only if a policy
lets your role see it, and every list is filtered to your company. Opening
another company's record by URL returns **404**, not 403 — deliberately, so the
existence of other companies' data is not confirmed.

| Area | Dispatcher | Accountant |
|---|---|---|
| Tickets / bookings | View | View |
| Passengers | View | View |
| Trips | **View + manage** | View |
| Routes | **View + manage** | View |
| Stations | **View + manage** | — |
| Vehicles | View | — |
| Vehicle types | View | — |
| Seat layouts | View | — |
| Drivers | View | — |
| Branches | View | View |
| Tax definitions | — | **View + manage** |
| Sales agents | — | **View + manage** |
| Company record | — | — |
| Employees | — | — |

"Manage" means create, edit and delete. Blank means the screen is not
available to you at all.

### Pages, as opposed to resources

| Page | Who can open it |
|---|---|
| **Live operations** (العمليات المباشرة) | Operational roles |
| **Counter sales** (مبيعات الشباك) | Company Admin, Branch Manager, **Dispatcher** |
| **Daily counter report** | Company Admin, Branch Manager, **Accountant** |
| **Analytics** | Company Admin, Branch Manager, **Accountant** |
| **Report builder** | Company Admin, Branch Manager, **Accountant** |
| **Driver performance** | Company Admin, Branch Manager, **Dispatcher** |
| **Settings** | Company Admin only |

---

## 3. Day-to-day work

### Selling at the counter

**مبيعات الشباك / Counter sales** takes a walk-in sale end to end: pick the
trip, pick the seats, take payment, produce the ticket.

Walk-in passengers who have no account are given a synthetic account keyed to
their phone number, so their booking still has an owner and still appears in
history.

If the sale is attributed to a **sales agent**, a commission entry is written
to an immutable ledger at the same time.

### Cancelling a booking

From the **Tickets** list, open the booking and use the cancel action.

**Passengers can now cancel their own bookings** from *My Trips*, so routine
requests should stop reaching you. They can cancel an unpaid pay-later booking
at any time, and a paid booking up to **2 hours before their pickup stop's
departure**. Inside that window the button disappears and they will contact you
— that is the case your action still exists for.

Refunds follow your company's policy. A refund credits the passenger's wallet
and notifies them.

### Watching trips run

**العمليات المباشرة / Live operations** is the dispatcher's screen: trips in
progress, and driver positions where drivers are sharing.

Dispatchers, branch managers and company admins can also open a trip's tracking
page directly. Accountants cannot: reconciling takings is not a reason to watch
where a bus is. Staff of another operator never can, whatever their role is
called.

Remember the rule from the driver side: a driver who is not currently reporting
**disappears** rather than freezing. An absent bus means "not reporting", not
"not running".

### Trips

Dispatchers can create and edit trips: route, vehicle, driver, date, scheduled
departure. Assigning a driver notifies them; unassigning notifies them too.

Cancelling a trip **automatically refunds every booking on it** and notifies
every passenger. Treat it as a significant action.

---

## 4. Reports

| Report | What it tells you |
|---|---|
| **Daily counter report** | What was sold at the counter today, for reconciliation |
| **Analytics** | Trips, bookings, revenue and occupancy for your company |
| **Report builder** | Build your own query across the company's data |
| **Driver performance** | Per-driver trip and punctuality figures |

### Read the metric names carefully

Dashboard tiles mean exactly what their sub-caption says, and some are easy to
misread:

- **"المسافرون اليوم / Passengers today"** counts **occupied seats**, not
  distinct people. One person booking three seats counts as three.
- **"رحلات اليوم / Trips today"** counts **scheduled** trips excluding
  cancelled ones.
- **"التذاكر المحجوزة اليوم"** counts bookings in state confirmed, boarded or
  completed — pending and cancelled are excluded.

### The "today" boundary

Reporting now follows **your own timezone**, set on your profile. If you set
nothing, **Africa/Cairo** is used.

This was previously UTC for everyone, which meant "today's takings" showed
*yesterday's* between midnight and roughly 03:00 Cairo — right for twenty-one
hours a day and wrong for three, which is exactly the pattern that makes people
stop trusting a dashboard.

Two things worth knowing:

- Stored timestamps are unchanged. Only the grouping into days moved.
- If two colleagues sit in different countries, they will legitimately see
  different figures for "today" near midnight. Both are correct for where they
  are.

---

## 5. Exports and notifications

Reports can be exported; exports run as background jobs, so a large export
appears when it is ready rather than blocking your screen.

You will receive notifications for operational and finance events that belong
to your role — for example failed refunds and cancelled trips reach the people
who can act on them.

---

## 6. What you cannot do

- See or touch another company's data — the panel is hard-scoped to yours
- Reach the platform panel at `/admin`
- Manage employees or company settings (Company Admin only)
- Change your own role
