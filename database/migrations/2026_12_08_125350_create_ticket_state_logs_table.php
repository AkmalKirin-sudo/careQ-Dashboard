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
        Schema::create('ticket_state_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('queue_tickets')->cascadeOnDelete();
            $table->enum('from_state', ['scheduled', 'waiting', 'engaged', 'completed', 'missed'])->nullable();
            $table->enum('to_state', ['scheduled', 'waiting', 'engaged', 'completed', 'missed']);
            $table->string('event_name');
            $table->enum('actor_type', ['patient', 'staff', 'system'])->default('system');
            $table->foreignId('triggered_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['ticket_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ticket_state_logs');
    }
};
