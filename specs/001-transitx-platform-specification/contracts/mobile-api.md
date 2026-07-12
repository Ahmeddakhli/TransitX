# Mobile Client API: TransitX Platform

**Created**: 2026-07-04
**Purpose**: REST + WebSocket endpoints optimized for the Flutter Passenger and Driver Apps.

---

## 1. Driver App Endpoints

### GET `/api/v1/driver/trips`
Retrieve assigned trips for the authenticated driver.

**Response (200 OK)**:
```json
{
  "success": true,
  "data": {
    "trips": [
      {
        "id": "e4f3a9e1-6d7c-48c2-a9b0-13f5d601b000",
        "reference_number": "TRX-20260715-001",
        "route_name": "Cairo → Minya",
        "departure_time": "2026-07-15T08:00:00+02:00",
        "status": "scheduled",
        "passengers_count": 42
      }
    ]
  }
}
```

### POST `/api/v1/driver/trips/{id}/status`
Update the active trip status.

**Request Body**:
```json
{
  "status": "in_progress",
  "current_stop_id": "f5a3b2d1-7c8b-4a90-82d1-2e7c58ab0001",
  "delay_minutes": 15,
  "delay_reason": "Heavy traffic at toll gate"
}
```

**Response (200 OK)**:
```json
{
  "success": true,
  "message": "Trip status updated successfully"
}
```

---

## 2. Real-Time Tracking (WebSockets)

Used by the Passenger app to track bus locations and by the Driver app to publish GPS coordinates.

### Channel: `private-trips.{trip_id}`

#### Client Event Published by Driver App: `client-gps-update`
```json
{
  "latitude": 30.0444,
  "longitude": 31.2357,
  "speed_kph": 85.5,
  "heading": 180.0,
  "timestamp": 1783321200
}
```

#### Broadcasted Server Event Received by Passengers: `trip-location-updated`
```json
{
  "trip_id": "e4f3a9e1-6d7c-48c2-a9b0-13f5d601b000",
  "status": "in_progress",
  "location": {
    "latitude": 30.0444,
    "longitude": 31.2357
  },
  "estimated_arrival_at_next_stop": "2026-07-15T09:15:00+02:00"
}
```
