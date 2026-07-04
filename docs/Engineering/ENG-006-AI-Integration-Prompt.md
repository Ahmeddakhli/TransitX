# ENG-006 · AI Integration Prompt
> **AI Integration — Laravel AI & OpenAI Integration**
> Version: 1.0 | Status: ACTIVE | Laravel AI · GPT-4o

---

## 1. AI Use Cases in TransitX

| Use Case | Type | Priority |
|---|---|---|
| AI Booking Assistant (chatbot) | Conversational | P1 |
| Demand Forecasting | Predictive | P2 |
| Dynamic Pricing Suggestions | Optimization | P2 |
| Driver Performance Analysis | Analytics | P2 |
| Natural Language Reports | Generative | P2 |
| Anomaly Detection | Monitoring | P3 |
| Route Optimization | Operational | P3 |
| Sentiment Analysis (reviews) | NLP | P3 |

---

## 2. Tech Stack

- **Laravel AI** (`laravel/ai` ^0.8.1) — official Laravel AI package
- **OpenAI GPT-4o** — primary LLM
- **Prism** — for structured AI outputs
- **Vector DB** — pgvector in PostgreSQL for embeddings

---

## 3. AI Agent Architecture

```
User (Passenger App / Admin Panel)
    ↓
AI Controller (HTTP layer)
    ↓
AgentOrchestrator
    ├── BookingAgent       — handles booking intents
    ├── TripQueryAgent     — answers trip questions
    ├── ReportAgent        — generates natural language reports
    └── SupportAgent       — handles support queries
    ↓
Tool Registry (Laravel AI Tools)
    ├── SearchTripsTools
    ├── GetBookingTool
    ├── CreateBookingTool
    ├── GetWalletBalanceTool
    └── GetReportTool
```

---

## 4. AI Configuration

```php
// config/ai.php (already exists in TransitX)
return [
    'default' => env('AI_DEFAULT_PROVIDER', 'openai'),

    'providers' => [
        'openai' => [
            'api_key'   => env('OPENAI_API_KEY'),
            'model'     => env('OPENAI_MODEL', 'gpt-4o-mini'),
            'max_tokens'=> 4096,
        ],
    ],

    'agents' => [
        'booking_assistant' => [
            'model'       => 'gpt-4o',
            'temperature' => 0.3,
            'system_prompt_path' => 'ai/prompts/booking-assistant.md',
        ],
        'report_generator' => [
            'model'       => 'gpt-4o',
            'temperature' => 0.1,
            'system_prompt_path' => 'ai/prompts/report-generator.md',
        ],
    ],
];
```

---

## 5. Booking Assistant Agent

```php
<?php

declare(strict_types=1);

namespace Modules\AI\Agents;

use Laravel\AI\Agent;
use Laravel\AI\Attributes\Tool;
use Modules\Trip\Services\TripSearchService;
use Modules\Booking\Actions\CreateBookingAction;
use Modules\Booking\DataTransferObjects\CreateBookingDto;

final class BookingAssistantAgent extends Agent
{
    protected string $systemPrompt = <<<PROMPT
    You are TransitX AI — the intelligent booking assistant for transportation company.
    You help passengers:
    1. Find available trips between stations
    2. Check seat availability and fares
    3. Create bookings
    4. Check their booking history
    5. Answer questions about trips and routes

    Always respond in the same language the user writes in (Arabic or English).
    Always confirm booking details before creating a booking.
    Be concise, helpful, and professional.

    Current date: {{ current_date }}
    User: {{ user_name }} ({{ user_id }})
    Wallet balance: {{ wallet_balance }}
    PROMPT;

    public function __construct(
        private readonly TripSearchService $tripSearch,
        private readonly CreateBookingAction $createBooking,
    ) {}

    #[Tool(
        name: 'search_trips',
        description: 'Search for available trips between two stations on a given date',
    )]
    public function searchTrips(
        string $from_station_name,
        string $to_station_name,
        string $date,
        int $passengers = 1,
    ): array {
        // Resolve station names to IDs using fuzzy search
        $fromStation = Station::search($from_station_name)->first();
        $toStation   = Station::search($to_station_name)->first();

        if (! $fromStation || ! $toStation) {
            return ['error' => "Station not found. Available stations: " . Station::pluck('name')->join(', ')];
        }

        $trips = $this->tripSearch->search(
            fromStationId: $fromStation->id,
            toStationId: $toStation->id,
            date: $date,
            passengers: $passengers,
        );

        return $trips->map(fn ($trip) => [
            'id'             => $trip->id,
            'reference'      => $trip->reference_number,
            'route'          => $trip->route->name,
            'departure_time' => $trip->scheduled_departure->format('H:i'),
            'arrival_time'   => $trip->scheduled_arrival->format('H:i'),
            'duration'       => $trip->estimated_duration_human,
            'fare'           => $trip->fare_formatted,
            'available_seats'=> $trip->available_seats,
            'vehicle_type'   => $trip->vehicle->vehicleType->name,
        ])->toArray();
    }

    #[Tool(
        name: 'create_booking',
        description: 'Create a booking after user confirms all details',
    )]
    public function createBooking(
        string $trip_id,
        string $pickup_station_name,
        string $dropoff_station_name,
        string $payment_method = 'wallet',
        ?string $coupon_code = null,
    ): array {
        // Implementation...
        return ['booking_reference' => 'TRX-2026-001', 'status' => 'confirmed'];
    }
}
```

---

## 6. AI-Powered Reports

```php
<?php

declare(strict_types=1);

namespace Modules\AI\Actions;

use Illuminate\Support\Facades\AI;
use Modules\Reports\Services\ReportDataService;

final class GenerateNaturalLanguageReportAction
{
    public function __construct(
        private readonly ReportDataService $reportData,
    ) {}

    public function execute(string $tenantId, string $reportType, array $params): string
    {
        $data = $this->reportData->collect($tenantId, $reportType, $params);

        $prompt = view("ai.prompts.{$reportType}", ['data' => $data])->render();

        $response = AI::generate(
            prompt: $prompt,
            options: [
                'model'       => 'gpt-4o',
                'temperature' => 0.2,
                'max_tokens'  => 2048,
            ],
        );

        return $response->text();
    }
}
```

---

## 7. Demand Forecasting

```php
<?php

declare(strict_types=1);

namespace Modules\AI\Services;

final class DemandForecastService
{
    /**
     * Predicts expected passenger demand for a route on a future date.
     * Uses historical booking data + external factors (holidays, weather).
     */
    public function forecastDemand(string $routeId, string $date): DemandForecast
    {
        $historicalData = $this->getHistoricalBookings($routeId, $date);
        $seasonalFactors = $this->getSeasonalFactors($date);
        $events = $this->getNationalEvents($date);

        $prompt = <<<PROMPT
        Analyze the following transportation demand data and predict passenger count for {$date}:

        Historical weekly average: {$historicalData['weekly_avg']} passengers
        Historical same-day last year: {$historicalData['same_day_last_year']} passengers
        Seasonal factor: {$seasonalFactors['multiplier']}x
        National events: {$events->join(', ')}

        Provide:
        1. Predicted passenger count (low, mid, high estimate)
        2. Confidence level (%)
        3. Key factors affecting demand
        4. Recommendation (add trips, reduce capacity, dynamic pricing)

        Respond in JSON format.
        PROMPT;

        $response = AI::generate($prompt, ['model' => 'gpt-4o-mini', 'temperature' => 0.1]);

        return DemandForecast::fromJson($response->json());
    }
}
```

---

## 8. Dynamic Pricing Engine

```php
<?php

declare(strict_types=1);

namespace Modules\AI\Services;

final class DynamicPricingService
{
    /**
     * Calculates a suggested fare multiplier based on:
     * - Current seat availability
     * - Historical demand for this route/time
     * - Days until departure
     * - Current competitor pricing (if available)
     */
    public function getSuggestedMultiplier(
        string $tripId,
        int $availableSeats,
        int $totalSeats,
    ): PricingRecommendation {
        $occupancyRate = 1 - ($availableSeats / $totalSeats);
        $daysUntil = now()->diffInDays(Trip::find($tripId)->departure_at);

        return match (true) {
            $occupancyRate > 0.90 && $daysUntil < 2  => new PricingRecommendation(1.30, 'high_demand'),
            $occupancyRate > 0.75                     => new PricingRecommendation(1.15, 'moderate_demand'),
            $occupancyRate < 0.30 && $daysUntil < 1  => new PricingRecommendation(0.85, 'low_demand_discount'),
            default                                   => new PricingRecommendation(1.00, 'standard'),
        };
    }
}
```

---

## 9. AI System Prompt Files

Store system prompts as Markdown files for easy editing:

```
resources/ai/prompts/
├── booking-assistant.md      # Passenger booking assistant
├── driver-assistant.md       # Driver support assistant
├── report-generator.md       # Executive report generation
├── support-agent.md          # Customer support agent
└── demand-forecast.md        # Demand analysis prompts
```

---

## 10. AI Safety Rules

1. **Never expose tenant data** to other tenants in AI context
2. **Always include tenant scope** in all AI-generated SQL or queries
3. **Limit AI autonomy**: AI can READ data freely but WRITE requires human confirmation
4. **Log all AI interactions** to `ai_conversations` table (already in migrations)
5. **Rate limit AI endpoints**: 20 requests/minute per user
6. **Cost monitoring**: Track token usage per tenant for billing
