# ENG-021 · UX Engineering Rules
> **UX Engineering — Filament & Flutter UI Standards**
> Version: 1.0 | Status: ACTIVE

---

## 1. UX Engineering Philosophy

> "A beautiful interface that doesn't work is worthless. A working interface that's ugly loses customers. Build both."

TransitX UI must feel like a **premium SaaS product** — not a traditional admin panel. Every screen should make users feel confident, informed, and in control.

---

## 2. Design Principles

### 2.1 Information Density
Show the right amount of information — not too little, not too much.

```
❌ Minimal (too sparse):
[Trip ID: uuid-here]
Click to see details

✅ Optimal:
Cairo → Minya          08:00 → 13:00    42 passengers   ● Scheduled
TRX-20260715-001       Via 6th October  12 seats left    Today
```

### 2.2 Status Always Visible
Users should never have to guess the status of anything:
- Trips: `● Scheduled` `● Boarding` `● In Progress` `● Completed` `● Cancelled`
- Bookings: `● Pending` `● Confirmed` `● Boarded` `● Completed` `● Cancelled`
- Vehicles: `● Active` `● In Maintenance` `● Inactive`

### 2.3 Destructive Actions Require Confirmation
```php
// ✅ Confirmation modal for dangerous actions
Tables\Actions\DeleteAction::make()
    ->requiresConfirmation()
    ->modalHeading('Cancel Trip')
    ->modalDescription('This will notify all passengers and process refunds. This cannot be undone.')
    ->modalSubmitActionLabel('Yes, Cancel Trip')
    ->color('danger'),
```

### 2.4 Every Empty State Tells a Story
```php
// ✅ Beautiful empty state
->emptyStateHeading('No trips scheduled today')
->emptyStateDescription('Create your first trip for today to get started.')
->emptyStateIcon('heroicon-o-calendar')
->emptyStateActions([
    Tables\Actions\CreateAction::make()
        ->label('Schedule a Trip')
        ->icon('heroicon-o-plus'),
])
```

### 2.5 Loading States — Always
Never show a blank page. Use skeletons or spinners:
- **Skeleton loading** for data tables and cards (preferred)
- **Spinner** for in-place form submissions only
- **Progress bar** for multi-step processes (bulk import, report generation)

---

## 3. Filament UI Rules

### Color Usage
```php
// Semantic colors — always use semantic, never arbitrary
->color('success')  // Green: completed, active, credit
->color('warning')  // Amber: delayed, expiring, attention needed
->color('danger')   // Red: cancelled, error, debit, expired
->color('info')     // Blue: in progress, informational
->color('gray')     // Neutral: scheduled, draft, inactive
->color('primary')  // Purple: primary actions only
```

### Badge Standards
```php
// Status badges MUST have consistent colors across ALL resources
// Define a central StatusColor helper

final class StatusColor
{
    public static function forTrip(TripStatus $status): string
    {
        return match ($status) {
            TripStatus::Scheduled  => 'gray',
            TripStatus::Boarding   => 'warning',
            TripStatus::InProgress => 'info',
            TripStatus::Completed  => 'success',
            TripStatus::Cancelled  => 'danger',
            TripStatus::Delayed    => 'warning',
        };
    }

    public static function forBooking(BookingStatus $status): string
    {
        return match ($status) {
            BookingStatus::Pending   => 'warning',
            BookingStatus::Confirmed => 'info',
            BookingStatus::Boarded   => 'primary',
            BookingStatus::Completed => 'success',
            BookingStatus::Cancelled => 'danger',
            BookingStatus::Refunded  => 'gray',
        };
    }
}
```

### Table Column Rules
```php
// ✅ Every table must have:
->columns([
    // 1. A reference/identifier column (copyable, mono font)
    TextColumn::make('reference_number')
        ->copyable()
        ->fontFamily('mono')
        ->searchable(),

    // 2. A descriptive column (what is this?)
    TextColumn::make('route.name')
        ->description(fn (Trip $trip) => $trip->departure_at->format('d M Y'))
        ->searchable(),

    // 3. Status badge
    BadgeColumn::make('status')
        ->color(fn (Trip $trip) => StatusColor::forTrip($trip->status)),

    // 4. Key metric
    TextColumn::make('bookings_count')
        ->counts('bookings')
        ->badge()
        ->label('Passengers'),

    // 5. Date (sortable)
    TextColumn::make('created_at')
        ->dateTime('d M Y, H:i')
        ->sortable()
        ->toggleable(isToggledHiddenByDefault: true),
])
->defaultSort('created_at', 'desc')
->striped()   // Alternating row colors for readability
```

### Form Section Rules
```php
// ✅ Group related fields in sections
Forms\Components\Section::make('Basic Details')
    ->description('Core trip information')
    ->icon('heroicon-o-map')
    ->schema([...])
    ->columns(2),

Forms\Components\Section::make('Schedule')
    ->schema([...])
    ->collapsible()    // Allow collapsing non-primary sections
    ->columns(3),

Forms\Components\Section::make('Advanced')
    ->schema([...])
    ->collapsible()
    ->collapsed(),     // Start collapsed for rarely-used settings
```

---

## 4. Typography Standards

### Filament (Web)
```css
/* Primary font: Inter (Latin) + Cairo (Arabic) */
font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;

/* When locale is ar */
[lang="ar"] { font-family: 'Cairo', 'Inter', sans-serif; }

/* Monospace for IDs, codes, reference numbers */
.font-mono { font-family: 'JetBrains Mono', 'Fira Code', monospace; }
```

### Font Sizes
| Use Case | Size | Weight |
|---|---|---|
| Page title | 22px | 700 |
| Section heading | 16px | 600 |
| Table header | 13px | 500 |
| Table cell | 14px | 400 |
| Badge | 12px | 500 |
| Caption | 12px | 400 |
| Monospace ID | 13px | 400 |

---

## 5. Mobile UX Rules (Flutter)

### Navigation Pattern
- **Bottom tab bar** for main sections (max 5 tabs)
- **Drawer** for secondary navigation on tablet
- **Stack navigation** for drill-down flows

### Touch Targets
- Minimum tap target: **44×44px** (Apple HIG / Material Design)
- Add padding to small elements to meet minimum

### Feedback Rules
```dart
// ✅ Immediate feedback for every user action
// 1. Tap on button → visual state change immediately
// 2. API call in progress → loading indicator
// 3. Success → success snackbar
// 4. Error → error dialog with recovery action

// ✅ Optimistic UI for common actions
// Example: Show booking as confirmed immediately, revert if API fails
```

### Offline States
Every screen must handle:
1. **Loading state** — skeleton or shimmer
2. **Error state** — with retry button
3. **Empty state** — with action prompt
4. **Offline state** — show cached data with banner

---

## 6. RTL Support Rules

```dart
// Flutter — always use directional widgets
Padding(
    padding: EdgeInsetsDirectional.only(start: 16, end: 8),  // ✅
    // NOT: EdgeInsets.only(left: 16, right: 8)               // ❌
)

// Text alignment
Text(
    'مرحباً',
    textDirection: TextDirection.rtl,  // For RTL text in LTR context
)

// Icons that have direction
Icon(Icons.arrow_forward_ios)  // Flips automatically with Directionality widget
```

```css
/* Filament — RTL-aware layout */
.form-label {
    text-align: start;  /* ✅ — works in both LTR and RTL */
    /* NOT text-align: left */  /* ❌ */
}
```

---

## 7. Error State Design

Error messages must be:
- **Human-readable** — not "Error 409"
- **Actionable** — tell user what to do
- **Localized** — in user's language

```php
// ✅ Good error message
Notification::make()
    ->title('هذا المقعد محجوز')
    ->body('المقعد رقم 12A محجوز على هذا المسار. يرجى اختيار مقعد آخر.')
    ->danger()
    ->actions([
        Action::make('choose_seat')
            ->label('اختر مقعداً آخر')
            ->button(),
    ])
    ->send();

// ❌ Bad error message
Notification::make()
    ->title('Error')
    ->body('Booking failed: UNIQUE constraint violation on seat_allocations')
    ->danger()
    ->send();
```

---

## 8. Dashboard Cards — Design Specification

```
┌──────────────────────────────┐
│  [icon]  Revenue Today       │  ← label (13px, gray)
│                              │
│  EGP 24,500                  │  ← value (28px, bold)
│                              │
│  ↑ 12% vs yesterday          │  ← trend (13px, green/red)
│  ▁▂▃▅▆▇  (sparkline)         │  ← mini chart
└──────────────────────────────┘
```

Rules:
- Card border: `1px solid rgba(0,0,0,0.06)` in light, `1px solid rgba(255,255,255,0.08)` in dark
- Card padding: `24px`
- Border radius: `12px`
- Shadow: `0 2px 8px rgba(0,0,0,0.04)`
- Hover: subtle lift `transform: translateY(-2px)`

---

## 9. Responsive Breakpoints

| Breakpoint | Width | Layout |
|---|---|---|
| Mobile | < 640px | Single column, bottom nav |
| Tablet | 640–1024px | 2 columns, sidebar collapsed |
| Desktop | > 1024px | Full layout, sidebar expanded |
| Wide | > 1280px | 4-column grids for dashboards |
