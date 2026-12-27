<?php

namespace App\Http\Requests;

use App\Enums\TicketState;
use App\Models\QueueTicket;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class StoreFeedbackRequest extends FormRequest
{
    private ?QueueTicket $resolvedTicket = null;

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('comment'))) {
            $trimmed = trim($this->input('comment'));

            $this->merge([
                'comment' => $trimmed === '' ? null : $trimmed,
            ]);
        }
    }

    /**
     * Guard 1 & Guard 2:
     * 1. Resolve the QueueTicket by UUID (HTTP 404 if missing).
     * 2. Verify the caller's session_token matches the ticket's patient (HTTP 403 if missing/invalid).
     */
    public function authorize(): bool
    {
        $uuid = (string) $this->route('uuid');

        $this->resolvedTicket = QueueTicket::query()
            ->with('patient:id,session_token')
            ->where('uuid', $uuid)
            ->firstOrFail();

        $providedToken = $this->header('X-Session-Token');

        if (! is_string($providedToken) || trim($providedToken) === '') {
            $bodyToken = $this->input('session_token');
            $providedToken = is_string($bodyToken) ? trim($bodyToken) : '';
        } else {
            $providedToken = trim($providedToken);
        }

        $expectedToken = $this->resolvedTicket->patient?->session_token;

        if ($providedToken === '' || ! is_string($expectedToken) || ! hash_equals($expectedToken, $providedToken)) {
            return false;
        }

        return true;
    }

    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('This ticket does not belong to your session.');
    }

    /**
     * Guard 3 & Guard 4:
     * 3. Confirm the ticket has reached the completed FSM state (HTTP 422 otherwise).
     * 4. Validate rating (1-5) and optional comment (max 500 chars).
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        if ($this->ticket()->state !== TicketState::Completed) {
            throw ValidationException::withMessages([
                'state' => ['Feedback can only be submitted after your consultation is completed.'],
            ]);
        }

        return [
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function ticket(): QueueTicket
    {
        return $this->resolvedTicket ?? QueueTicket::query()
            ->where('uuid', (string) $this->route('uuid'))
            ->firstOrFail();
    }
}
