<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Adds the ERD-conformant patient_id / room_id foreign keys and
     * backfills them from the legacy string columns, which are kept
     * for now and dropped by a follow-up migration after the new
     * application code has been deployed.
     */
    public function up(): void
    {
        Schema::table('queue_tickets', function (Blueprint $table) {
            $table->foreignId('patient_id')->nullable()->after('patient_phone');
            $table->foreignId('room_id')->nullable()->after('room_number');
        });

        // Backfill consultation rooms from the distinct room_number
        // values per clinic, then link the tickets.
        foreach (DB::table('clinics')->get() as $clinic) {
            $roomNumbers = DB::table('queue_tickets')
                ->where('clinic_id', $clinic->id)
                ->whereNotNull('room_number')
                ->distinct()
                ->pluck('room_number');

            foreach ($roomNumbers as $roomNumber) {
                $roomId = DB::table('consultation_rooms')->insertGetId([
                    'clinic_id' => $clinic->id,
                    'room_number' => $roomNumber,
                    'status' => 'available',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('queue_tickets')
                    ->where('clinic_id', $clinic->id)
                    ->where('room_number', $roomNumber)
                    ->update(['room_id' => $roomId]);
            }

            // Backfill patients from distinct name + phone pairs, then
            // link the tickets. Session tokens are pre-generated for
            // the Phase 2 patient PWA.
            $patients = DB::table('queue_tickets')
                ->where('clinic_id', $clinic->id)
                ->select('patient_name', 'patient_phone')
                ->distinct()
                ->get();

            foreach ($patients as $patient) {
                $patientId = DB::table('patients')->insertGetId([
                    'full_name' => $patient->patient_name,
                    'phone_number' => $patient->patient_phone,
                    'session_token' => (string) Str::uuid(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('queue_tickets')
                    ->where('clinic_id', $clinic->id)
                    ->where('patient_name', $patient->patient_name)
                    ->where('patient_phone', $patient->patient_phone)
                    ->update(['patient_id' => $patientId]);
            }
        }

        Schema::table('queue_tickets', function (Blueprint $table) {
            $table->foreign('patient_id')->references('id')->on('patients')->nullOnDelete();
            $table->foreign('room_id')->references('id')->on('consultation_rooms')->nullOnDelete();
            $table->index('patient_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('queue_tickets', function (Blueprint $table) {
            $table->dropForeign(['patient_id']);
            $table->dropIndex(['patient_id']);
            $table->dropForeign(['room_id']);
            $table->dropColumn(['patient_id', 'room_id']);
        });
    }
};
