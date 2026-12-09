<?php

namespace App\Models;

use App\Enums\TicketState;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketStateLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'ticket_id',
        'from_state',
        'to_state',
        'event_name',
        'actor_type',
        'triggered_by_user_id',
        'notes',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'from_state' => TicketState::class,
            'to_state' => TicketState::class,
            'created_at' => 'datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(QueueTicket::class, 'ticket_id')->withTrashed();
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by_user_id');
    }
}
