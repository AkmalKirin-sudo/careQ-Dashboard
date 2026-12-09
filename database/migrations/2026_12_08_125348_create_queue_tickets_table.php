<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('queue_tickets', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('clinic_id')->constrained()->cascadeOnDelete();
            $table->date('queue_date');
            $table->unsignedInteger('sequence_number');
            $table->string('ticket_number');
            $table->string('patient_name');
            $table->string('patient_phone')->nullable();
            $table->enum('state', ['scheduled', 'waiting', 'engaged', 'completed', 'missed'])->default('scheduled');
            $table->string('room_number')->nullable();
            $table->boolean('outer_geofence_verified')->default(false);
            $table->boolean('inner_geofence_verified')->default(false);
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('engaged_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('missed_at')->nullable();
            $table->timestamps();

            $table->unique(['clinic_id', 'queue_date', 'sequence_number']);
            $table->index(['clinic_id', 'queue_date', 'state']);
            $table->index(['clinic_id', 'queue_date', 'checked_in_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('queue_tickets');
    }
};
