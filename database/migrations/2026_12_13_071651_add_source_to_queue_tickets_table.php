<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Track how a ticket entered the queue: 'online' (patient PWA,
     * geofence-verified) or 'walk_in' (registered by staff at the
     * counter — physical presence attested by the staff member, so
     * the GPS verification flags remain honestly false).
     */
    public function up(): void
    {
        Schema::table('queue_tickets', function (Blueprint $table): void {
            $table->string('source', 20)->default('online')->after('ticket_number');
        });
    }

    public function down(): void
    {
        Schema::table('queue_tickets', function (Blueprint $table): void {
            $table->dropColumn('source');
        });
    }
};
