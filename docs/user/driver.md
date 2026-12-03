# Driver Guide — How to Use TransitX

**دليل السائق**

This covers the **web driver console**. A Flutter mobile app exists in the
repository but has no build targets committed, so the web console is what you
will actually use.

---

## 1. Signing in

Use the ordinary website sign-in at `/{locale}/login` — the same door
passengers use. You are recognised as a driver because your account is linked
to a driver record, not because you use a different login page.

Once signed in, go to `/{locale}/driver`.

> If `/driver` says you are not a driver, your user account is not linked to a
> driver record. Only your operator can fix that.

---

## 2. Your trip list

`/{locale}/driver` lists **only the trips assigned to you**. You cannot see
another driver's trips, and you cannot see trips belonging to another company.
This is enforced on the server.

You can filter the list (for example to upcoming trips).

Each entry shows the route, the date and the scheduled departure.

---

## 3. Running a trip — the live console

Open a trip to reach `/{locale}/driver/trips/{tripId}/live`.

The console gives you:

- the trip and its route
- the **passenger list** for that trip
- the **live map**
- a **sharing toggle**
- a manual **refresh** for positions

The server re-checks on every request that you are the driver assigned to this
trip. Opening someone else's trip URL will not work.

---

## 3a. Boarding and drop-off — scanning tickets

Added 2026-10-08. The console opens with a **trip summary** (seats booked of
capacity, on board / waiting / got off, paid online, sold at the counter, and
cash still to collect on board) and a **Scan ticket** button.

| Ticket state when scanned | What happens |
|---|---|
| Confirmed (paid) | Boarded |
| Pending (pay on boarding) | Shows the amount due; **Cash received — board passenger** marks it paid and boards it in one step |
| Boarded | A repeated scan is idempotent and reports already on board; use the explicit **Got off** row action to complete the booking |
| Completed / cancelled / refunded / other trip | Refused, with the reason |

The camera uses the browser's native `BarcodeDetector` where available (Chrome
on Android) and falls back to jsQR (iPhone Safari), which is downloaded only on
those devices. **The camera needs HTTPS** (or localhost). Typing the reference,
or the **Board** / **Got off** buttons on each passenger row, does the same.

Only the ticket reference is read from the code; the trip is always the one the
console is open for, so a ticket for another trip can never be boarded.
Implementation: `Modules/Booking/app/Actions/ScanBoardingPassAction.php`.

## 4. Sharing your location

### Why it is needed

Passengers watching the trip see the bus move only while your device is
reporting. Without it, their map has no bus on it, and they have no way to know
whether to leave for the station.

### Turning it on

1. Press the sharing toggle in the console.
2. Your **browser** asks for location permission. Accept it.
3. Your position starts publishing.

Press the toggle again to stop.

### What gets sent

Only **latitude and longitude**. The name shown next to your position is taken
from your trip record on the server — never from the browser — so it cannot be
altered by anyone, including you.

The server stamps its **own clock** on every position. Your device's clock is
not used and not trusted.

### What is NOT recorded

TransitX stores a **current position only**. It does **not** store:

- accuracy
- heading
- speed
- your device's timestamp
- any location history or track

Each new position **replaces** the previous one. When the trip ends, or you
stop sharing, the position is gone. There is no journey trail to review later.

This is a deliberate design, and worth knowing: if your operator ever needs a
record of where the bus went, this system cannot provide it.

---

## 5. What happens when things go wrong

| Situation | What happens |
|---|---|
| **You deny browser permission** | No position is published. Nothing else breaks — the console still works, passengers just see no bus. |
| **GPS is switched off on the device** | Same: no position, no error cascade. |
| **You lose signal** | Your last position expires after **60 seconds** and you vanish from passengers' maps. |
| **You close the browser / go offline** | Same as above — you disappear rather than freezing in place. |
| **Signal comes back** | Press share again (or it resumes) and your position reappears immediately. |
| **You stop sharing deliberately** | You are removed from the map at once, not after a delay. |

The 60-second expiry is the **entire** staleness mechanism. There is no
"last seen 5 minutes ago" indicator anywhere. A position is either live or
absent. That is intentional: a frozen marker asserts something untrue.

### Keep the screen awake

Because position publishing happens in the browser, a phone that sleeps or a
tab that is backgrounded may stop reporting. Keep the console in the
foreground for the trip.

---

## 6. Your passengers

The console lists the passengers booked on the trip. Passengers who have chosen
to share their own location appear on your map, so you can see who is waiting
where. Passengers who have not shared simply do not appear — that is their
choice, not a fault.

The name beside a passenger's position comes from their booking, and the name
beside yours comes from the trip. Neither is supplied by a browser, so nobody
can appear on the map as somebody else.

---

## 7. Your performance

If your operator has granted it, a **driver performance** view is available in
the company panel. Access depends on your role; a driver-only account sees its
own trips and its own performance, and nothing else about the company.

---

## 8. Notifications you will receive

| Notification | Meaning |
|---|---|
| **Trip assigned** | A trip has been put on your schedule. |
| **Trip unassigned** | A trip has been taken off your schedule. |
| **Trip cancelled** | A trip you were driving is not running. |

---

## 9. Troubleshooting

**The map shows me in the wrong place.**
Browser geolocation indoors can be far off — it falls back to network
positioning. Outdoors with a clear view it corrects itself.

**Passengers say they cannot see the bus.**
Check the sharing toggle is on, the browser permission is granted, the tab is
in the foreground, and you have signal.

**"You are not the driver assigned to this trip."**
You have opened a trip that is not yours, or your driver record is not linked
to the trip. Ask dispatch.

**The page asks me to sign in again mid-trip.**
Your session expired. Sign in and reopen the console; sharing resumes.
