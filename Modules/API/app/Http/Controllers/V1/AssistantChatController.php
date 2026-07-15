<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Laravel\Ai\Contracts\ConversationStore;
use Modules\AI\Agents\BookingAssistantAgent;

/**
 * Chat endpoint for the AI Booking Assistant.
 *
 * POST /api/v1/assistant/chat
 */
class AssistantChatController extends Controller
{
    use ApiResponds;

    public function __construct(
        private readonly ConversationStore $conversationStore,
    ) {
    }

    /**
     * Process a chat message from the passenger.
     *
     * Body:
     *   - message (string, required): The passenger's message.
     *   - conversation_id (string, optional): Existing conversation UUID to continue.
     *
     * Response:
     *   - reply (string): The assistant's reply text.
     *   - conversation_id (string): The conversation UUID.
     */
    public function chat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => 'required|string|min:1|max:2000',
            'conversation_id' => 'nullable|string|uuid|exists:agent_conversations,id',
        ]);

        /** @var \App\Models\User $user */
        $user = $request->user();

        // Create a fresh agent instance per request to avoid state leakage
        /** @var BookingAssistantAgent $agent */
        $agent = App::make(BookingAssistantAgent::class);
        $agent->withUserContext($user->id);

        $conversationId = $validated['conversation_id'] ?? null;

        if ($conversationId) {
            // Continue existing conversation
            $agent->continue($conversationId, $user);
        } else {
            // Start a new conversation
            $agent->forUser($user);
        }

        // Get the AI response
        $response = $agent->prompt(
            prompt: $validated['message'],
        );

        // If this is a new conversation, store it to get a conversation ID
        if ($conversationId === null) {
            $conversationId = $this->conversationStore->storeConversation(
                userId: $user->id,
                title: mb_substr($validated['message'], 0, 100),
            );
        }

        return $this->respondSuccess([
            'reply' => $response->text,
            'conversation_id' => $conversationId,
        ]);
    }
}
