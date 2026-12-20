<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Departure-alert intelligence columns. Privacy note: these are
     * SCALAR values computed during the existing Haversine geofence
     * check — raw GPS (lat, lon) is still discarded immediately and
     * never persisted (FYP privacy claim).
     */
    public function up(): void
    {
        Schema::table('queue_tickets', function (Blueprint $table): void {
            // Haversine distance in meters, recorded once at draw time
            // for remote PWA tickets (walk-ins stay null).
            $table->unsignedInteger('initial_distance_m')->nullable()->after('inner_geofence_verified');

            // Deterministic travel estimate derived from the distance
            // above (urban driving speed, see config/careq.php).
            $table->unsignedSmallInteger('estimated_travel_mins')->nullable()->after('initial_distance_m');

            // One-shot alert latch: set once, survives refreshes, and
            // guards against duplicate broadcasts via conditional update.
            $table->timestamp('departure_alert_sent_at')->nullable()->after('missed_at');
        });
    }

    public function down(): void
    {
        Schema::table('queue_tickets', function (Blueprint $table): void {
            $table->dropColumn(['initial_distance_m', 'estimated_travel_mins', 'departure_alert_sent_at']);
        });
    }
};
