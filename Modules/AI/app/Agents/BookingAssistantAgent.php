<?php

declare(strict_types=1);

namespace Modules\AI\Agents;

use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;
use Modules\AI\Tools\CheckSeatAvailabilityTool;
use Modules\AI\Tools\CreateBookingTool;
use Modules\AI\Tools\GetWalletBalanceTool;
use Modules\AI\Tools\SearchTripsTool;
use Stringable;

/**
 * Conversational AI booking assistant for TransitX.
 *
 * Provides natural-language trip search, seat availability checks,
 * wallet balance queries, and booking creation via tool-calling.
 *
 * Uses the laravel/ai package's tool-calling pattern where each tool
 * is a dedicated class implementing the Tool contract.
 */
class BookingAssistantAgent implements Agent, Conversational, HasTools
{
    use Promptable;
    use RemembersConversations;

    /**
     * @param  SearchTripsTool          $searchTrips
     * @param  CheckSeatAvailabilityTool  $checkSeatAvailability
     * @param  GetWalletBalanceTool      $getWalletBalance
     * @param  CreateBookingTool         $createBooking
     */
    public function __construct(
        private readonly SearchTripsTool $searchTrips,
        private readonly CheckSeatAvailabilityTool $checkSeatAvailability,
        private readonly GetWalletBalanceTool $getWalletBalance,
        private readonly CreateBookingTool $createBooking,
    ) {
    }

    /**
     * The system instructions for the booking assistant.
     */
    public function instructions(): Stringable|string
    {
        return file_get_contents(resource_path('ai/prompts/booking-assistant.md')) ?: 'You are a helpful booking assistant for TransitX.';
    }

    /**
     * The tools available to the booking assistant.
     *
     * @return array<int, \Laravel\Ai\Contracts\Tool>
     */
    public function tools(): iterable
    {
        return [
            $this->searchTrips,
            $this->checkSeatAvailability,
            $this->getWalletBalance,
            $this->createBooking,
        ];
    }

    /**
     * Set the authenticated user context on tools that need it.
     */
    public function withUserContext(string $userId): static
    {
        $this->getWalletBalance->withUser($userId);
        $this->createBooking->withUser($userId);

        return $this;
    }

    /**
     * Get the maximum number of conversation messages to include.
     */
    protected function maxConversationMessages(): int
    {
        return 50;
    }
}
