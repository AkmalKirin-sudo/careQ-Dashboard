<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Drops the legacy denormalized patient/room string columns after
     * the ERD-conformant patient_id / room_id foreign keys have been
     * backfilled and the new application code has been deployed.
     */
    public function up(): void
    {
        Schema::table('queue_tickets', function (Blueprint $table) {
            $table->dropColumn(['patient_name', 'patient_phone', 'room_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('queue_tickets', function (Blueprint $table) {
            $table->string('patient_name')->after('ticket_number');
            $table->string('patient_phone', 20)->nullable()->after('patient_name');
            $table->string('room_number', 20)->nullable()->after('patient_phone');
        });
    }
};
