<?php

namespace App\Events;

use App\Models\QueueTicket;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * "Leave Now" departure alert for a remote scheduled patient, fired
 * when their estimated wait approaches the travel time needed to
 * reach the clinic. Broadcast on the ticket's existing capability
 * channel so the PWA receives it live.
 */
class DepartureAlertTriggered implements ShouldBroadcastNow
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public QueueTicket $ticket,
        public int $estimatedWaitMins,
        public int $estimatedTravelMins,
    ) {}

    /**
     * Same public per-ticket channel the PWA already subscribes to
     * (the UUID is an unguessable capability token).
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel('ticket.'.$this->ticket->uuid),
        ];
    }

    public function broadcastAs(): string
    {
        return 'DepartureAlertTriggered';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'ticket_uuid' => $this->ticket->uuid,
            'ticket_number' => $this->ticket->ticket_number,
            'estimated_wait_mins' => $this->estimatedWaitMins,
            'estimated_travel_mins' => $this->estimatedTravelMins,
            'initial_distance_m' => $this->ticket->initial_distance_m,
            'message' => sprintf(
                'Time to leave for the clinic now — about %d min travel time, ~%d min estimated wait.',
                $this->estimatedTravelMins,
                $this->estimatedWaitMins,
            ),
            'sent_at' => now()->toIso8601String(),
        ];
    }
}
