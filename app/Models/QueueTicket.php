<?php

namespace App\Models;

use App\Enums\TicketState;
use Database\Factories\QueueTicketFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class QueueTicket extends Model
{
    /** @use HasFactory<QueueTicketFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'uuid',
        'clinic_id',
        'patient_id',
        'room_id',
        'queue_date',
        'sequence_number',
        'ticket_number',
        'source',
        'state',
        'outer_geofence_verified',
        'inner_geofence_verified',
        'initial_distance_m',
        'estimated_travel_mins',
        'departure_alert_sent_at',
        'scheduled_at',
        'checked_in_at',
        'engaged_at',
        'completed_at',
        'missed_at',
    ];

    protected function casts(): array
    {
        return [
            'uuid' => 'string',
            'queue_date' => 'date',
            'state' => TicketState::class,
            'outer_geofence_verified' => 'boolean',
            'inner_geofence_verified' => 'boolean',
            'initial_distance_m' => 'integer',
            'estimated_travel_mins' => 'integer',
            'departure_alert_sent_at' => 'datetime',
            'scheduled_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'engaged_at' => 'datetime',
            'completed_at' => 'datetime',
            'missed_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(ConsultationRoom::class, 'room_id');
    }

    public function stateLogs(): HasMany
    {
        return $this->hasMany(TicketStateLog::class, 'ticket_id');
    }

    public function feedback(): HasOne
    {
        return $this->hasOne(Feedback::class, 'ticket_id');
    }

    public function scopeForClinicOnDate(Builder $query, int $clinicId, ?string $queueDate = null): Builder
    {
        // Use Malaysian clinic time for date scoping — the server runs
        // UTC but the clinic operates on MYT, so a ticket drawn at 8 AM
        // MYT (0 AM UTC) has queue_date = the MYT calendar date, not the
        // UTC date.
        $localDate = $queueDate ?? now()->timezone('Asia/Kuala_Lumpur')->toDateString();

        return $query
            ->where('clinic_id', $clinicId)
            ->whereDate('queue_date', $localDate);
    }

    public function scopeInState(Builder $query, TicketState $state): Builder
    {
        return $query->where('state', $state->value);
    }

    /**
     * Waiting time in minutes from on-site check-in until being called to a room.
     */
    public function waitingTimeMinutes(): ?float
    {
        if ($this->checked_in_at === null) {
            return null;
        }

        $end = $this->engaged_at
            ?? ($this->missed_at ?? now());

        return round($this->checked_in_at->diffInMinutes($end), 1);
    }
}
