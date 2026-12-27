<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreFeedbackRequest;
use App\Models\Feedback;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;

class TicketFeedbackController extends Controller
{
    /**
     * Submit anonymous post-visit feedback for a completed ticket.
     *
     * Server-side guards enforced in strict order:
     * 1. Ticket lookup by UUID (404) — StoreFeedbackRequest::authorize()
     * 2. Ownership check via session_token (403) — StoreFeedbackRequest::authorize()
     * 3. FSM state guard: completed only (422) — StoreFeedbackRequest::rules()
     * 4. Rating (1-5) & comment (<= 500) validation (422) — StoreFeedbackRequest::rules()
     * 5. Duplicate prevention via exists check + unique constraint catch (409)
     */
    public function store(StoreFeedbackRequest $request, string $uuid): JsonResponse
    {
        $ticket = $request->ticket();

        if ($ticket->feedback()->exists()) {
            return response()->json([
                'message' => 'Feedback has already been submitted for this visit.',
            ], 409);
        }

        $validated = $request->validated();

        try {
            $feedback = Feedback::query()->create([
                'ticket_id' => $ticket->id,
                'rating' => (int) $validated['rating'],
                'comment' => $validated['comment'] ?? null,
            ]);
        } catch (QueryException $exception) {
            if ($this->isUniqueConstraintViolation($exception)) {
                return response()->json([
                    'message' => 'Feedback has already been submitted for this visit.',
                ], 409);
            }

            throw $exception;
        }

        return response()->json([
            'message' => 'Thank you for your feedback.',
            'submitted_at' => $feedback->created_at?->toIso8601String(),
        ], 201);
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        return (string) $exception->getCode() === '23000'
            || (string) ($exception->errorInfo[0] ?? '') === '23000';
    }
}
