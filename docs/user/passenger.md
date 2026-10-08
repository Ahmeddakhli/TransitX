# Passenger Guide — How to Use TransitX

**دليل الراكب**

Everything below is on the public website. You reach it at `/ar` (Arabic) or
`/en` (English). Most of it works **without an account**; the parts that need
one are marked.

---

## 1. Getting started

### Do I need an account?

No, not to search or to look up a ticket. You need one to keep a booking
history, hold a wallet balance, or collect loyalty points.

| Action | Account needed? |
|---|---|
| Search trips | No |
| See seat availability and fares | No |
| Track a trip live | **Yes** — and you must hold a booking on that trip |
| Look up a ticket by reference | No |
| Book a seat | Yes |
| Wallet, loyalty, booking history | Yes |

### Register

1. Header → **إنشاء حساب / Register** (`/{locale}/register`).
2. Fill in your name, phone and password.
3. Submit. You are signed in.

### Sign in

`/{locale}/login`. Sign-in is by **phone number with a one-time code (OTP)**.
The code is sent by SMS.

> **Before launch:** SMS delivery depends on an SMS provider being configured.
> On an unconfigured install no code arrives. If you are testing and no SMS
> comes, that is the provider, not your phone.

### Your profile

`/{locale}/profile` — update your details, change your password, and choose
your **timezone**.

Times are shown in your timezone. If you set nothing, Cairo time is used. This
changes how dates are *displayed and grouped* — it never moves a booking.

---

## 2. Searching for a trip

Go to **احجز رحلة / Book a trip** (`/{locale}/booking`).

1. **From** — pick a departure station.
2. **To** — pick a destination station.
3. **Date** — pick the travel date.
4. Optionally tick **ذهاب وعودة / Round trip** and pick a return date.
5. Press **ابحث عن الرحلات / Search**.

There is also **عرض رحلات اليوم كلها / Show all of today's trips** if you just
want to see what is running.

### Narrowing the results

Once results appear you can filter and sort them:

- **نوع الحافلة / Bus type** — Standard, VIP, and any other type the operator runs
- **Time of day** — morning / afternoon / evening
- **Maximum fare**
- **Sort** — by price, or by departure time

### The map

Press **عرض الخريطة / Show map** to see stations on a map. The map is
OpenStreetMap via Leaflet.

### Finding a station near you

Where the interface offers it, TransitX can find the stations nearest to a
point you choose. This is a real geographic search, not a text match.

> **Not yet offered.** The search exists in the backend but no screen or API
> endpoint exposes it yet; today stations are found by name.

> **Requires PostGIS.** On an install whose database does not have the PostGIS
> extension, proximity search is unavailable and the site falls back to
> searching station **names**. It tells you rather than silently returning
> nothing.

---

## 3. Booking a seat

1. Press a trip in the results.
2. **Choose your seats** (`/{locale}/booking/seats/{trip}`). The seat map shows
   which seats are taken. Pick one or more.
3. Press continue to reach **checkout**.
4. At checkout you can enter a **coupon code**; the discount is previewed
   before you commit.
5. Choose how to pay (below), then confirm.
6. You land on the **confirmation** page, which carries your booking reference
   and a **QR code e-ticket**. There is a **Print / Save PDF** button.

### Round trips

If you searched for a round trip, you pick seats for the outbound leg, then for
the return leg, and pay for **both in one transaction**. The two bookings share
a group reference so they appear together. If the operator has set a round-trip
discount on that route, it is applied to the return leg automatically.

### Group bookings

You can book more than one seat in a single transaction; they are created
together under one group reference.

---

## 4. Paying

The website offers **two** payment methods today:

| Method | What happens |
|---|---|
| **المحفظة / Wallet** | Your TransitX balance is debited immediately and the booking is confirmed. |
| **الدفع عند الصعود / Pay on boarding** ("pay later") | No money moves now. You pay the operator when you board. |

> **Paying by card.** A card payment for a booking runs through your wallet:
> the card is charged, your wallet is credited, and the booking is paid from it
> in the same step. You will see two lines in your wallet history — the card
> payment and the seat — which is what lets the operator match a card dispute
> to a specific trip.
>
> Your booking stays **Pending** until your bank confirms the payment. Returning
> to the site is not what confirms it; the bank's confirmation is.

> **At the time of writing, no card payment has been processed in a live
> environment.** The flow is built and tested but has not yet been run against a
> real payment provider. Until an operator confirms otherwise, treat wallet
> top-up and pay-on-boarding as the dependable routes.

### Pay-later has a deadline

A pay-later booking is **cancelled automatically** if it is not settled in
time, and the seat goes back on sale. The system checks every minute. Do not
assume an unpaid seat is held indefinitely.

### Your wallet

`/{locale}/wallet` shows your balance and a paginated transaction history, and
lets you **top up**. The minimum top-up is **10.00 EGP** and the maximum is
**10,000.00 EGP** per transaction.

Top-ups go through a real payment provider (Paymob, Fawry or Stripe, depending
on what the operator has configured).

### Loyalty

`/{locale}/loyalty` lists the rewards available to you and lets you **redeem**
one. Points accrue from your travel.

---

## 5. Managing your bookings

### See your bookings

`/{locale}/my-trips`. You can filter by status: pending, confirmed, boarded,
completed, cancelled, refunded.

### Look up a ticket without signing in

`/{locale}/ticket/lookup` — enter the booking reference.

### Cancelling

Open **رحلاتي / My Trips** and press **إلغاء الحجز / Cancel booking** on the
booking. You will be asked to confirm.

| Your booking | What happens |
|---|---|
| **Pay on boarding**, not yet paid | Cancel at any time. Nothing was taken; the seat returns to sale immediately. |
| **Paid** | Cancel up to **2 hours before your pickup stop's departure**. The amount is returned to your wallet. |
| **Less than 2 hours before departure** | The button is not offered. Contact the operator. |
| Already travelled or already cancelled | Not cancellable. |

The two-hour window is measured from **your pickup stop**, not from the start of
the route — if you board midway, your own departure time is what counts.

Refunds go to your **wallet**, not back to the card. From there you can spend
them on another trip or ask the operator about withdrawal.

### Refunds

Refunds are issued by the operator, or automatically when **the operator
cancels a trip** — in that case every booking on that trip is refunded to the
wallet without you asking. You are notified.

### Rating a trip

After travelling: `/{locale}/my-trips/{bookingId}/rate`.

---

## 6. On the day of travel

### Your trip details

Your booking shows the route, the departure station, the scheduled departure
and arrival, the bus and its plate number, and the driver's name.

### Live tracking

Open `/{locale}/tracking/{tripId}` — the link on your booking. You see:

- the route drawn on the map
- the stops, with scheduled and actual times
- progress along the route
- the next stop
- the bus's live position **while the driver is sharing it**

### Sharing your own position

There is a **مشاركة موقعي / Share my location** button. It lets the driver see
where you are waiting. Your browser will ask permission first; if you refuse,
nothing else breaks — you simply are not shared.

Press it again to stop sharing.

### What "no bus on the map" means

The bus marker only appears while the driver's device is actively reporting.
Positions **expire after 60 seconds**. A driver who loses signal, closes the
app or stops sharing **disappears from the map** rather than freezing in the
last known spot. That is deliberate: a stuck marker claims the bus is somewhere
it is not.

So an empty map means "not reporting right now", not "the bus is not running".

> ### Who can see this page
>
> **Only people with a reason to be there.** You must be signed in *and* hold a
> booking on this trip. A tracking link on its own is no longer enough — a trip
> id identifies which bus is being asked about, not who is asking.
>
> Also admitted: the trip's driver, the operating company's dispatchers and
> managers, and platform administrators.
>
> Everyone else gets "not found" — including someone with a valid link, and
> including a passenger booked on a different trip. The refusal is deliberately
> identical to the one for a trip that does not exist, so the page cannot be
> used to discover which trips are real.
>
> Your position is shared only while you choose to share it, and only your own
> name and coordinates are ever published — both read from your booking by the
> server, never from your browser.

## 7. Notifications

`/{locale}/notifications` holds your notification history. You may also receive
SMS and push, depending on what the operator has enabled.

| Notification | What it means |
|---|---|
| **Booking created** | Your booking exists. If you chose pay-later, it is not paid yet. |
| **Booking confirmed** | Payment settled; the seat is yours. |
| **Trip reminder** | Sent about **2 hours** before departure. |
| **Trip delayed** | The operator has pushed the departure back. |
| **Trip cancelled** | The trip is not running. A refund follows automatically. |
| **Booking refunded** | Money has gone back to your wallet. |
| **Wallet top-up** | Your top-up settled. |

---

## 8. Other things on the site

- **حافلة خاصة / Private bus** (`/{locale}/private-bus`) — request a charter:
  bus type, passenger count, route, date, notes. An operator contacts you.
- **الأسئلة الشائعة / FAQs** (`/{locale}/faqs`)
- **Blog** (`/{locale}/blog`)
- **تواصل معنا / Contact** (`/{locale}/contact`)

---

## 9. Troubleshooting

**I never got my OTP code.**
The operator's SMS provider may not be configured, or your number may be
mistyped. Contact the operator.

**The map is blank.**
The map tiles come from an external service. If it is unreachable the rest of
the page still works — the trip details, stops and times are not affected.

**The bus is not showing on the tracking map.**
The driver is not sharing right now. See §6.

**My seat disappeared before I paid.**
Pay-later bookings expire and seats return to sale. Book again.

**"Spatial search is unavailable."**
The operator's database does not have PostGIS installed. Search by station
name instead. Tell the operator.

**I want to cancel and there is no button.**
Either the departure is less than two hours away, or the booking has already
travelled or been cancelled. Contact the operator.

**The tracking page says "not found".**
You need to be signed in with the account that holds the booking for that trip.
A link by itself is not enough any more.
