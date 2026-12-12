<?php

namespace App\Events;

use App\Models\QueueTicket;
use App\Services\QueueStateMachineService;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\App;

class QueueStateUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public QueueTicket $ticket) {}

    /**
     * Public clinic channel (staff dashboard & waiting-room screens)
     * plus a per-ticket channel for the patient PWA.
     *
     * The ticket channel is public by design: the ticket UUID is an
     * unguessable capability token that only the patient holding the
     * ticket can know — no account or login is required (zero-install
     * patient experience).
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel('clinic.'.$this->ticket->clinic_id.'.queue'),
            new Channel('ticket.'.$this->ticket->uuid),
        ];
    }

    public function broadcastAs(): string
    {
        return 'QueueStateUpdated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'ticket' => [
                'id' => $this->ticket->id,
                'uuid' => $this->ticket->uuid,
                'ticket_number' => $this->ticket->ticket_number,
                'patient_name' => $this->ticket->patient?->full_name,
                'state' => $this->ticket->state,
                'room_number' => $this->ticket->room?->room_number,
                'sequence_number' => $this->ticket->sequence_number,
                'outer_geofence_verified' => $this->ticket->outer_geofence_verified,
                'inner_geofence_verified' => $this->ticket->inner_geofence_verified,
                'scheduled_at' => $this->ticket->scheduled_at?->toIso8601String(),
                'checked_in_at' => $this->ticket->checked_in_at?->toIso8601String(),
                'engaged_at' => $this->ticket->engaged_at?->toIso8601String(),
                'completed_at' => $this->ticket->completed_at?->toIso8601String(),
                'missed_at' => $this->ticket->missed_at?->toIso8601String(),
            ],
            'new_state' => $this->ticket->state?->value,
            'room_number' => $this->ticket->room?->room_number,
            'server_timestamp' => now()->toIso8601String(),
            'summary' => App::make(QueueStateMachineService::class)
                ->stateCounts($this->ticket->clinic_id, $this->ticket->queue_date?->toDateString()),
        ];
    }
}
