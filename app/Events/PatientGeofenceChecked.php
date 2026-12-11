<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Broadcast whenever a patient's geofence status changes (e.g. a
 * simulated or real location check). Only the derived distance and
 * booleans are broadcast — never the raw coordinates.
 */
class PatientGeofenceChecked implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  array{distance_m: float, outer_geofence_verified: bool, inner_geofence_verified: bool}  $result
     */
    public function __construct(
        public string $ticketNumber,
        public int $clinicId,
        public array $result,
    ) {}

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel('clinic.'.$this->clinicId.'.queue'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'PatientGeofenceChecked';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'ticket_number' => $this->ticketNumber,
            'distance_m' => $this->result['distance_m'],
            'outer_geofence_verified' => $this->result['outer_geofence_verified'],
            'inner_geofence_verified' => $this->result['inner_geofence_verified'],
            'server_timestamp' => now()->toIso8601String(),
        ];
    }
}
