<?php

namespace Database\Seeders;

use App\Enums\TicketEvent;
use App\Enums\TicketState;
use App\Enums\UserRole;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Clinic;
use App\Models\ConsultationRoom;
use App\Models\Patient;
use App\Models\QueueTicket;
use App\Models\User;
use App\Services\GeofenceService;
use App\Services\QueueStateMachineService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ClinicDemoSeeder extends Seeder
{
    public function __construct(
        private GeofenceService $geofence,
        private QueueStateMachineService $stateMachine,
    ) {}

    /**
     * Seeds one Malaysian public clinic with its consultation rooms, a
     * default staff account, and 15 realistic tickets spread across all
     * 5 FSM states with morning timestamps (8:00 AM - 11:00 AM) so the
     * dashboard and Chart.js analytics render immediately.
     */
    public function run(): void
    {
        // Avoid WebSocket delivery failures while seeding.
        config(['broadcasting.default' => 'log']);

        $clinic = Clinic::query()->updateOrCreate(
            ['code' => 'KKJ'],
            [
                'name' => 'Klinik Kesihatan Jasin',
                'latitude' => 2.3100,
                'longitude' => 102.4300,
                'outer_radius_m' => 5000,
                'inner_radius_m' => 100,
                'moh_wait_target_mins' => 60,
            ],
        );

        User::query()->updateOrCreate(
            ['email' => 'staff@careq.test'],
            [
                'name' => 'Jasin Front Desk',
                'clinic_id' => $clinic->id,
                'role' => UserRole::Staff,
                'password' => 'password',
                'email_verified_at' => now(),
            ],
        );

        User::query()->updateOrCreate(
            ['email' => 'admin@careq.test'],
            [
                'name' => 'Jasin Clinic Admin',
                'clinic_id' => $clinic->id,
                'role' => UserRole::Admin,
                'password' => 'password',
                'email_verified_at' => now(),
            ],
        );

        $rooms = collect(range(1, 4))->map(
            fn (int $number) => ConsultationRoom::query()->firstOrCreate(
                ['clinic_id' => $clinic->id, 'room_number' => "Room {$number}"],
                ['status' => 'available'],
            ),
        );

        // Reseeding must not duplicate demo tickets: force delete so
        // sequence numbers restart cleanly (soft delete would retain
        // the unique (clinic, date, sequence) slots).
        $clinic->tickets()->forceDelete();

        // Clinic day starts 08:00 Malaysia time (the app displays and
        // buckets analytics in Asia/Kuala_Lumpur while the server runs UTC).
        $base = now()->timezone('Asia/Kuala_Lumpur')->startOfDay()->setTime(8, 0)->timezone('UTC');

        $plan = [
            // Completed consultations.
            ['patient' => 'Aisyah binti Hamid', 'sched' => 0, 'check_in' => 8, 'wait' => 42, 'consult' => 22],
            ['patient' => 'Tan Wei Ling', 'sched' => 10, 'check_in' => 21, 'wait' => 55, 'consult' => 18],
            ['patient' => 'Muhammad Firdaus bin Roslan', 'sched' => 25, 'check_in' => 38, 'wait' => 70, 'consult' => 25],
            ['patient' => 'Siti Nurhaliza binti Omar', 'sched' => 65, 'check_in' => 78, 'wait' => 35, 'consult' => 15],
            ['patient' => 'Rajesh a/l Murugan', 'sched' => 100, 'check_in' => 112, 'wait' => 50, 'consult' => 30],

            // Missed: scheduled but never checked in within the window.
            ['patient' => 'Lim Chong Wei', 'sched' => 30, 'timeout' => 95],
            // Missed: checked in, absent when called.
            ['patient' => 'Nurul Izzah binti Kamarul', 'sched' => 75, 'check_in' => 90, 'wait' => 65, 'no_show' => true],

            // Currently engaged (in consultation).
            ['patient' => 'Wong Mei Fong', 'sched' => 115, 'check_in' => 128, 'wait' => 82, 'engaged' => true],
            ['patient' => 'Ahmad Zulhilmi bin Ismail', 'sched' => 150, 'check_in' => 163, 'wait' => 45, 'engaged' => true],

            // Waiting (on-site ready).
            ['patient' => 'Kavitha a/p Selvam', 'sched' => 130, 'check_in' => 140],
            ['patient' => 'Hafiz bin Abdullah', 'sched' => 145, 'check_in' => 158],
            ['patient' => 'Chong Siew Ying', 'sched' => 155, 'check_in' => 170],

            // Scheduled (off-site, outer geofence verified).
            ['patient' => 'Farah Nabila binti Zulkifli', 'sched' => 175],
            ['patient' => 'Gan Zhi Hao', 'sched' => 180],
            ['patient' => 'Nabilah binti Karim', 'sched' => 190],
        ];

        foreach ($plan as $entry) {
            $scheduledAt = $base->copy()->addMinutes($entry['sched']);

            $patient = Patient::query()->create([
                'full_name' => $entry['patient'],
                'phone_number' => '01'.random_int(10000000, 99999999),
                'session_token' => (string) Str::uuid(),
            ]);

            $ticket = $this->stateMachine->issueTicket(
                clinic: $clinic,
                patient: $patient,
                actorType: 'patient',
                at: $scheduledAt,
            );

            if (isset($entry['timeout'])) {
                $this->stateMachine->transition(
                    ticket: $ticket,
                    event: TicketEvent::CheckInTimeout,
                    actorType: 'system',
                    notes: 'Check-in window elapsed without arrival',
                    at: $base->copy()->addMinutes($entry['timeout']),
                );

                continue;
            }

            if (isset($entry['check_in'])) {
                $checkedInAt = $base->copy()->addMinutes($entry['check_in']);

                // The patient's device verified its position near the
                // clinic before check-in — run the real geofence check
                // with simulated coordinates (~20-90 m north).
                $coordinates = GeofenceService::coordinatesOffsetFrom($clinic, random_int(20, 90));
                $this->geofence->markVerified($ticket, $coordinates['latitude'], $coordinates['longitude']);

                $this->stateMachine->transition(
                    ticket: $ticket,
                    event: TicketEvent::CheckIn,
                    actorType: 'patient',
                    at: $checkedInAt,
                );

                if (isset($entry['no_show'])) {
                    $this->stateMachine->transition(
                        ticket: $ticket,
                        event: TicketEvent::NoShow,
                        actorType: 'staff',
                        notes: 'Patient absent when called',
                        at: $checkedInAt->copy()->addMinutes($entry['wait']),
                    );

                    continue;
                }

                if (isset($entry['engaged']) || isset($entry['consult'])) {
                    // Occupancy rule: one consultation per room at a
                    // time — pick a room that is not already holding
                    // an unfinished consultation.
                    $occupiedRoomIds = QueueTicket::query()
                        ->where('clinic_id', $clinic->id)
                        ->whereDate('queue_date', $base->toDateString())
                        ->where('state', TicketState::Engaged)
                        ->pluck('room_id');

                    $engagedAt = $checkedInAt->copy()->addMinutes($entry['wait']);
                    $freeRooms = $rooms->reject(fn (ConsultationRoom $r) => $occupiedRoomIds->contains($r->id));

                    if ($freeRooms->isEmpty()) {
                        $oldestEngaged = QueueTicket::query()
                            ->where('clinic_id', $clinic->id)
                            ->whereDate('queue_date', $base->toDateString())
                            ->where('state', TicketState::Engaged)
                            ->orderBy('engaged_at')
                            ->first();

                        if ($oldestEngaged !== null) {
                            $this->stateMachine->transition(
                                ticket: $oldestEngaged,
                                event: TicketEvent::FinishSession,
                                actorType: 'staff',
                                notes: 'Session completed to free room for next patient (seeder)',
                                at: $engagedAt,
                            );
                        }

                        $freeRooms = $rooms;
                    }

                    $room = $freeRooms->random();

                    try {
                        $this->stateMachine->transition(
                            ticket: $ticket,
                            event: TicketEvent::CallToRoom,
                            actorType: 'staff',
                            room: $room,
                            at: $engagedAt,
                        );
                    } catch (InvalidStateTransitionException $roomError) {
                        continue;
                    }

                    if (isset($entry['consult'])) {
                        $this->stateMachine->transition(
                            ticket: $ticket,
                            event: TicketEvent::FinishSession,
                            actorType: 'staff',
                            notes: "Consultation completed in {$room->room_number}",
                            at: $engagedAt->copy()->addMinutes($entry['consult']),
                        );
                    }
                }
            }
        }

        $counts = $this->stateMachine->stateCounts($clinic->id);
        $total = array_sum($counts);

        $this->command?->info("Seeded {$total} demo tickets: ".collect($counts)
            ->map(fn (int $count, string $state) => "{$count} {$state}")
            ->implode(', '));
    }
}
