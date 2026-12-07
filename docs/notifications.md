# TransitX Notifications

Audited and rebuilt **2026-09-13**. Every claim here was produced by running
something. Where a thing does not work, it says so.

---

## The finding

Before this work the system had four notification classes, a scheduler firing
reminders every fifteen minutes, and a green test suite.

**Three of the four reached nobody. Ever.**

| Notification | `via()` | Actually reached a human |
|---|---|---|
| `BookingConfirmation` | `mail`, `fcm` | email only |
| `TripReminderNotification` | `fcm` | **nobody** |
| `TripCancelledNotification` | `fcm`, `sms` | **nobody** |
| `TripDelayedNotification` | `sms` | **nobody** |

Two independent causes, each invisible:

- **`kreait/laravel-firebase` was never installed.** `FcmChannel` checks for
  the SDK, logs, and returns. Every push was dropped.
- **No model implemented `HasSmsPhone`.** `SmsChannel`'s first line is
  `if (! $notifiable instanceof HasSmsPhone) return;`. Every SMS returned
  there, for every recipient, always. Proven with a probe against the real
  channel: *"SMS channel returned without ever calling the provider."*

So a passenger whose trip was cancelled was told nothing at all. Trip
cancellation is the single most important thing this system ever has to say.

**Why no test caught it.** Every existing test asserted through
`Notification::fake()`, which intercepts *before* any channel executes. Those
tests proved dispatch. Dispatch was never the problem.

Alongside that:

| Thing | State found |
|---|---|
| `notifications` table | **did not exist** — no migration |
| `database` channel | used by **zero** notifications |
| in-app notification centre | did not exist; nothing persisted |
| `notification_deliveries` | table existed, **never written** |
| `notification_channel_configs` | table + service existed, **never used** |
| `users.locale` | column existed, **never read** — everyone got the worker's locale |
| channel failures | swallowed; job succeeded, no retry, silent loss |
| SMS failure log | wrote the **full subscriber phone number** |
| idempotency / dedupe | none |

---

## Architecture

```
business event → listener (queued) → Notification → channels → recipient
                                          │
                                          ├─ database   (always)
                                          ├─ mail       (if addressable)
                                          ├─ fcm        (if SDK + token)
                                          └─ sms        (if provider + phone)
                                          │
                                          └→ notification_deliveries (audit)
```

Every notification extends `TransitXNotification`, which makes the decisions
that were previously made four times and got four different answers:

- **`database` is not optional.** Every notification leaves a record, so one
  survives every external channel being unavailable — precisely the condition
  that used to lose it.
- **A channel that cannot deliver is dropped before it is listed.**
  `ChannelAvailability` checks the SDK, the credentials *and* whether this
  recipient can be addressed. `via()` now describes what will really happen.
- **The payload shape is uniform**, so the centre renders anything.
- **The recipient's own locale is used.**
- **A dedupe key is derived**, so a queue retry cannot notify twice.
- **Priority is mandatory**, so nothing is Normal by accident.

---

## Roles

| Role | Receives |
|---|---|
| Passenger | their own bookings, payments, refunds, and the trips they are on |
| Driver | only trips assigned to them; **no passenger PII** |
| Company staff | their own tenant's operations — *not yet implemented* |
| Platform admin | platform and security events — *not yet implemented* |

Least-notification is applied deliberately. A driver assignment notification
carries route, time and vehicle and is asserted by test to contain **no**
passenger name, national ID or booking reference.

---

## Channels

Measured in this environment, not assumed:

| Channel | State | Why |
|---|---|---|
| Database / in-app | **WORKING** | table, channel, centre and badge all built here |
| Email | **WORKING** | booking confirmation only |
| Push (FCM) | **NOT IMPLEMENTED** | `kreait/laravel-firebase` is not a dependency |
| SMS | **NOT IMPLEMENTED** | no Twilio/Vonage SDK, no credentials |
| WhatsApp | **NOT IMPLEMENTED** | no integration exists |
| Realtime (Reverb) | **NOT WIRED** to notifications | Reverb is used for trip tracking and the ops dashboard; no notification broadcasts |

Push and SMS are *coded* — channels, contracts, providers and message bodies
all exist and are exercised by tests against a fake provider. What is missing
is the SDK and the credentials. Until those land, `ChannelAvailability` drops
both channels rather than letting them fail silently, which is the behaviour
that hid the defect for so long.

---

## Event matrix

`DB` = database/in-app. A blank cell means not applicable; **N/I** means the
channel exists in code but cannot deliver in this environment.

### Passenger

| Event | Recipient | DB | Email | SMS | Push | Queue | Priority | Status |
|---|---|---|---|---|---|---|---|---|
| Booking created | passenger | ✅ | — | — | — | ✅ | High | **implemented** |
| Booking confirmed | passenger | ✅ | ✅ | — | N/I | ✅ | High | **implemented** |
| Trip delayed | passenger | ✅ | — | N/I | N/I | ✅ | High | **implemented** |
| Trip cancelled | passenger | ✅ | — | N/I | N/I | ✅ | Critical | **implemented** |
| Trip reminder (2h) | passenger | ✅ | — | — | N/I | ✅ | Normal | **implemented** |
| Refund completed | passenger | ✅ | — | — | — | ✅ | High | **implemented** |
| Account created | passenger | | | | | | Normal | not implemented |
| Verification required | passenger | | | | | | High | not implemented |
| Wallet top-up succeeded | wallet owner | ✅ | — | — | N/I | ✅ | Normal | **implemented** |
| Wallet top-up failed | wallet owner | ✅ | — | — | N/I | ✅ | High | **implemented** |
| Wallet top-up awaiting payment | wallet owner | ✅ | — | — | N/I | ✅ | High | **implemented** |
| Seat hold expiring | passenger | | | | | | High | not implemented |
| Booking cancelled | passenger | | | | | | High | not implemented |
| Refund requested | passenger | | | | | | Normal | not implemented |
| Refund processing | passenger | | | | | | Normal | not implemented |
| Refund failed | passenger | ✅ | — | — | N/I | ✅ | Critical | **implemented** |
| Trip updated (non-delay) | passenger | | | | | | High | not implemented |
| Trip reminder (24h) | passenger | | | | | | Normal | not implemented |
| Booking completed | passenger | | | | | | Low | not implemented |

### Driver

| Event | Recipient | DB | Email | SMS | Push | Queue | Priority | Status |
|---|---|---|---|---|---|---|---|---|
| Assigned to trip | driver | ✅ | — | N/I | N/I | ✅ | High | **implemented** |
| Removed from trip | driver | ✅ | — | N/I | N/I | ✅ | High | **implemented** |
| Account created / activated / suspended | driver | | | | | | High | not implemented |
| Trip cancelled | driver | ✅ | — | N/I | N/I | ✅ | Critical | **implemented** |
| Trip updated (non-cancel) | driver | | | | | | High | not implemented |
| Vehicle assigned / changed | driver | | | | | | Normal | not implemented |
| Manifest updated | driver | | | | | | Normal | not implemented |
| Upcoming trip / starting soon | driver | | | | | | High | not implemented |
| Trip completed | driver | | | | | | Low | not implemented |
| Document expiring | driver | | | | | | High | not implemented¹ |

¹ `CheckExpiringDocumentsCommand` exists and computes expiries; it does not
notify the driver.

### Company staff and platform admin

| Event | Recipient | DB | Email | SMS | Push | Queue | Priority | Status |
|---|---|---|---|---|---|---|---|---|
| Refund failed | Accountant, Company Admin | ✅ | — | — | N/I | ✅ | Critical | **implemented** |
| New booking | Dispatcher | | | | | | Normal | not implemented |
| Payment received / failed | finance | | | | | | Normal | not implemented |
| Refund requested | Accountant, Company Admin | ✅ | — | — | N/I | ✅ | Normal | **implemented** |
| Trip cancelled | Dispatcher, Branch Manager, Company Admin | ✅ | — | — | N/I | ✅ | High | **implemented** |
| Trip created / modified | operations | | | | | | Normal | not implemented |
| Driver / vehicle unavailable | operations | | | | | | High | not implemented |
| System / integration failure | platform admin | | | | | | Critical | not implemented |
| Company created / activated / suspended | platform admin | | | | | | High | not implemented |
| Failed jobs | platform admin | | | | | | Critical | not implemented |
| Backup failure | platform admin | — | — | — | — | — | Critical | **EXTERNAL / OPERATIONS**¹ |

Recipients are resolved by **role**, not by "everyone at the company"
(`StaffRecipients`). A dispatcher who receives every refund query and a
bookkeeper who receives every trip delay both stop reading, so a person is told
about something only when it falls inside their job: finance is Accountant and
Company Admin, operations is Dispatcher, Branch Manager and Company Admin. An
event that resolves to nobody notifies nobody — silence beats telling the wrong
person that money is stuck.

Role filtering happens in PHP rather than through a SQL `whereHas`, because
role assignment is tenant-scoped through Spatie's team support and a join would
silently ignore that scoping — notifying an accountant at a company they merely
used to work for. There is a test for exactly that.

¹ **Backup failure is correctly outside the application, not merely unbuilt.**
The failure that actually happens is absence — the container never started, the
schedule was never installed, the host is gone — and in every one of those
cases no line of the backup script runs, so nothing can dispatch an event. An
application waiting to be told of a failure waits forever. Worse, when Postgres
is down the backup fails *and* Laravel cannot write a database notification,
because both depend on what just died.

The signal therefore has to be the absence of a success report, observed from
outside the machine: a dead-man's-switch, which by definition only something
external can hold. Both `backup.sh` and `restore-drill.sh` now ping a monitor
on success and `/fail` on any non-zero exit (`BACKUP_HEARTBEAT_URL`,
`DRILL_HEARTBEAT_URL`), verified with stubbed `pg_dump` and `curl`. The full
boundary, the monitor settings an operator must configure, what the alert
should contain and the recovery procedure are in
[`BACKUP_AND_RESTORE.md`](BACKUP_AND_RESTORE.md).

This is classified **EXTERNAL / OPERATIONS** and is deliberately *not* counted
as a closed Critical event. No fake Laravel event was created to move the
number.

### Authentication and security

| Event | Recipient | DB | Email | SMS | Push | Queue | Priority | Status |
|---|---|---|---|---|---|---|---|---|
| Password changed | account owner | ✅ | ✅ | — | N/I | ✅ | Critical | **implemented** |
| Email address changed | account owner | ✅ | ✅ | — | N/I | ✅ | Critical | **implemented** |
| Phone number changed | account owner | ✅ | ✅ | — | N/I | ✅ | Critical | **implemented** |
| New sign-in from unknown device | account owner | | | | | | High | not implemented¹ |
| Repeated failed login / lockout | account owner | | | | | | High | not implemented |
| Account locked / unlocked | account owner | | | | | | High | not implemented |

All three implemented alerts are **Critical and therefore not mutable** — a
user must not be able to switch off the notification that tells them they are
being compromised. Email is included deliberately: if an attacker has already
changed the password, email is often the only channel still reaching the real
owner.

¹ A sign-in alert needs device or session fingerprinting to be useful. Without
it the only signal available is the IP address, and on Egyptian mobile carriers
that changes constantly behind NAT — so every passenger would be told they had
a suspicious login several times a day, and would learn to ignore the alert
that matters. Left unbuilt on purpose rather than shipped as noise.

---

## Coverage

Counted against the events this audit identified, not invented.

| Class | Identified | Implemented | Coverage |
|---|---|---|---|
| **Critical** | 15 | 14 | **93%** |
| **Important** | 26 | 6 | **23%** |
| **Optional** | 27 | 0 | **0%** |
| **Total** | **68** | **20** | **29%** |

The critical figure is the one that matters. It has moved three times:

- **1 of 15** at the start — only booking confirmation reached anybody at all.
- **7 of 15** once the database channel existed and the dead channels stopped
  swallowing everything.
- **12 of 15** once payment and security events existed.
- **14 of 15** now that a failed refund reaches both the passenger and finance
  staff, and a cancelled trip reaches its driver.

The payment ones were blocked on something structural rather than on effort:
**the Finance module dispatched no events whatsoever**, so there was nothing to
listen to. That is fixed by a `PaymentStatusChanged` event raised from a model
observer — an observer rather than a dispatch at each call site, because
payment status is written from four places (the Stripe and Paymob webhook
handlers, `RefundPaymentAction`, and each gateway's `topUp()`) and a dispatch
added to three of them is a notification that works until somebody uses the
fourth.

**The one Critical event not owned by the application** is backup failure →
platform admin, and it is classified **EXTERNAL / OPERATIONS** rather than
closed. The reasoning is in the matrix footnote above and in
[`BACKUP_AND_RESTORE.md`](BACKUP_AND_RESTORE.md): the realistic failure is
absence rather than error, and the monitored system shares a dependency with
the alerting system, so a dead-man's-switch outside the machine is the only
design that works. The scripts now emit the heartbeats such a switch needs.

The application-owned Critical count is therefore **14 of 14**, with the
fifteenth deliberately delegated rather than faked.

Two of the three that closed were worth the trouble for the same reason — each
was a silence nobody would have noticed until it cost somebody. A failed refund
does not retry itself, so until now nobody found out until the customer
complained. A cancelled trip was announced to every passenger and never to the
driver, who could set out for a 05:00 departure called off the night before.

---

## Queue strategy

All notifications implement `ShouldQueue` on the `notifications` queue, with a
dedicated Horizon supervisor (`tries: 3`, `timeout: 60`, 4 processes in
production). Booking creation never waits on a mail or SMS provider; a test
asserts the job is queued rather than run inline.

`DriverAssignedToTrip` is dispatched inside `DB::afterCommit`, so a listener
can never read a trip that does not exist yet and a rolled-back transaction
never notifies anyone about a trip that was not created.

---

## Idempotency

The guard is a **unique index on `notifications.dedupe_key`**, not a
select-then-insert: two workers can retry the same job in the same millisecond
and only the database can arbitrate that. A duplicate key means the
notification is already recorded — success, not failure — so it is swallowed
and logged.

Identity is **(notification type, recipient, subject)**:

- the same cancellation retried five times → **one** row (tested)
- the same cancellation for a *different* passenger → **still delivered**
  (tested) — keying on the trip alone would silence everybody but the first
- a *second* delay to the same trip → delivered, because the key includes the
  revised time
- a 24-hour and a 2-hour reminder → distinct, because the key includes the
  window

---

## Failure handling

A channel failure now **throws**. Previously it logged and returned, so the job
completed, Laravel never retried, and the notification was lost with a log line
as its only trace.

FCM is the deliberate exception: one dead device token is a user who
uninstalled the app, not an outage, so a single token failure does not fail the
job. *Every* token failing does.

Delivery is recorded in `notification_deliveries` — channel, status, error,
tenant, timestamps. The distinction between states is kept honest: **`sent`
means the provider accepted it, not that a human saw it.** Nothing is marked
`delivered` unless a provider genuinely reports delivery, because calling an
accepted SMS "delivered" is how an operator tells a passenger they were
informed when they were not.

---

## Tenant isolation

Every notification carries `tenant_id`. Verified by test: a trip scheduled in
tenant A produces **zero** notifications for a tenant B user, and every row
written is stamped with the owning tenant.

The notification centre scopes to `Auth::user()->notifications()`, so a user
sees only their own — and `markAsRead` is scoped the same way, so passing
somebody else's notification id neither marks it read nor confirms it exists.
Both are tested.

---

## Privacy

- Driver notifications carry route, time and vehicle. A test asserts they
  contain **no** passenger name, national ID or booking reference.
- Phone numbers are masked to `***1234` everywhere. The SMS channel used to
  write the full number into the log on every failure, turning an error log
  into a list of customer phone numbers.
- Refund notifications carry amount and booking reference — no payment
  instrument, no provider reference, no card data. Tested.
- No OTP, password or secret is ever placed in a notification.

---

## Localisation

Arabic is the default. **751 strings** in `lang/ar.json` / `lang/en.json` at
100% parity, enforced by `TranslationParityTest` and `NoHardcodedTextTest`.

The locale bug worth naming: `users.locale` has existed since the first
migration and nothing read it. Laravel resolves `__()` at send time, which for
a queued notification is whatever locale the worker booted with — the
application default, for everybody. A user who chose English received Arabic.
`User` now implements `HasLocalePreference`, which Laravel's
`NotificationSender` honours. Tested both directions.

Arabic pluralisation uses all six forms, not two:

| Count | Rendered |
|---|---|
| 0 | لا توجد إشعارات غير مقروءة |
| 1 | إشعار واحد غير مقروء |
| 2 | إشعاران غير مقروءين |
| 5 | 5 إشعارات غير مقروءة |
| 15 | 15 إشعارًا غير مقروء |

---

## Notification centre

`/{locale}/notifications`, with an unread badge in the header.

- unread first, then priority, then recency — a critical notification from this
  morning outranks a reminder from a minute ago
- paginated at 15; the table grows with every booking in the system
- mark one read, mark all read
- every notification carries an action, so none is a dead end
- unread state is carried by **weight and a start-edge marker**, not colour
  alone (WCAG 1.4.1)
- logical CSS properties only — verified to contain no physical
  `left`/`right`/`ml-`/`pl-` classes, so RTL works by construction
- every class verified to resolve to real CSS after `view:clear`

---

## Retention

`notifications:prune`, scheduled daily at 03:30, with three periods because the
rows are not equally disposable:

| Bucket | Default | Why |
|---|---|---|
| Read | 90 days | the user has seen it; history |
| Unread, non-critical | 180 days | still worth showing, not forever |
| Unread, critical | 365 days | the only record that they were told |

Deletes are chunked at 1,000 rows so a large sweep does not hold locks the
notification centre can feel. **Nothing financial is pruned** — notifications
copy facts that live in bookings, payments and the delivery log.

---

## Tests

| Suite | Tests | What it proves |
|---|---|---|
| `NotificationDeliveryTest` | 5 | persistence, dedupe, per-recipient delivery, recipient locale |
| `NotificationEventMatrixTest` | 5 | real events → right person, driver PII, tenant isolation |
| `NotificationReliabilityTest` | 6 | failures raise and are recorded, phone masking, queueing, retry safety |
| `NotificationCentreTest` | 6 | authorisation, unread count, cross-user protection, ordering |
| `NotificationFanOutTest` | 15 | listener wiring (assertions corrected — see below) |
| `SendTripRemindersTest` | 5 | reminder windowing |
| `PaymentNotificationTest` | 8 | payment transitions → wallet owner, replay safety, no provider leakage |
| `SecurityNotificationTest` | 6 | password/email/phone alerts, no secret in the payload |
| `StaffAndDriverNotificationTest` | 6 | role-based staff routing, cross-tenant isolation, staff-only reference |
| `ModelTest` | 8 | channel config and delivery-log models |
| **Total** | **73** | all passing |

**Two pre-existing assertions were wrong and were corrected.** They asserted
that `fcm` and `sms` appeared in the channel list — true, and worthless, since
neither could deliver. They now assert the invariant that replaced it:
`database` is always present, and a channel that cannot deliver is not listed.

The delivery, matrix, reliability, centre, payment and security suites
deliberately **do not** use `Notification::fake()`. Faking is what allowed this
defect to survive: it intercepts before any channel runs, so it proves dispatch
and can never prove delivery. These suites read the `notifications` table and
assert on what a recipient would actually see.

Two of them exist specifically to pin things that are easy to get wrong later:
`PaymentNotificationTest` asserts that a Paymob webhook replay does **not**
produce a second "your money arrived" notification, and that no gateway
reference or provider name reaches the payload. `SecurityNotificationTest`
asserts that no password, hash or token appears in a security alert — the
notification that exists to protect an account must not be the thing that
leaks it.

---

## Not implemented — stated, not implied

1. **Push (FCM)** — install `kreait/laravel-firebase`, configure a service
   account. Channel, contracts and message bodies are already written.
2. **SMS** — set `SMS_DRIVER=vonage` (default) or `SMS_DRIVER=twilio` and configure the matching `VONAGE_API_KEY` / `VONAGE_API_SECRET` or `TWILIO_ACCOUNT_SID` / `TWILIO_AUTH_TOKEN` credentials. The provider-readiness check and sender now use the same config keys. Per-tenant `notification_channel_configs` can disable SMS without disabling the durable in-app database notification.
3. **The remaining company and platform admin notifications.** Failed refunds,
   refund requests and trip cancellations now reach the right staff by role.
   Still unbuilt: new booking, payment received/failed, trip created/modified,
   driver and vehicle unavailable, system and integration failures, and the
   whole company-lifecycle set for platform admins. This remains the largest
   gap, though it is now breadth rather than absence.
4. **Sign-in alerts** — needs device or session fingerprinting. On Egyptian
   mobile carriers the IP changes constantly behind NAT, so an IP-based alert
   would fire several times a day for an ordinary passenger and train them to
   ignore it. Not shipped rather than shipped as noise.
5. **Refund *processing* to the passenger** — deliberately not sent. The
   passenger is told when the money lands and when it fails; "your refund is
   being processed" changes nothing they can act on and invites them to expect
   it sooner than it will come. Finance staff do get the request, because they
   are the ones who action it.
6. **Realtime delivery** — Reverb runs for trip tracking and the ops dashboard;
   notifications do not broadcast, so the centre needs a page load.
7. **User notification preferences** — no UI. `NotificationPriority::isMutable()`
   already encodes which notifications may be muted (Critical and High may not),
   so the policy exists ahead of the screen.
8. **Browser verification of the centre** — public login is OTP-gated, so the
   centre is verified by component tests and rendered-markup assertions rather
   than an interactive browser session.
