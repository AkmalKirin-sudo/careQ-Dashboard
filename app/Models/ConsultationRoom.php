<?php

namespace App\Models;

use Database\Factories\ConsultationRoomFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ConsultationRoom extends Model
{
    /** @use HasFactory<ConsultationRoomFactory> */
    use HasFactory;

    protected $fillable = [
        'clinic_id',
        'room_number',
        'status',
    ];

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(QueueTicket::class, 'room_id');
    }
}
