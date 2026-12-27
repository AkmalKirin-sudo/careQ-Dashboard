<?php

namespace Database\Seeders;

use App\Enums\TicketState;
use App\Models\Announcement;
use App\Models\Clinic;
use App\Models\Feedback;
use App\Models\QueueTicket;
use App\Models\User;
use Illuminate\Database\Seeder;

class SupportingModulesSeeder extends Seeder
{
    /**
     * Seeds sample clinic announcements and anonymous post-visit feedback
     * for the default clinic so both supporting modules are immediately
     * demonstrable on the PWA and Staff Dashboard.
     */
    public function run(): void
    {
        $clinic = Clinic::query()->where('code', 'KKJ')->first()
            ?? Clinic::query()->first();

        if ($clinic === null) {
            $this->command?->warn('No clinic found. Run ClinicDemoSeeder first.');

            return;
        }

        $author = User::query()
            ->where('clinic_id', $clinic->id)
            ->orderByRaw("CASE role WHEN 'admin' THEN 1 WHEN 'staff' THEN 2 ELSE 3 END")
            ->first();

        $announcements = [
            [
                'title' => 'Pharmacy Counter Extended Until 5:00 PM',
                'body' => 'Patients collecting repeat prescriptions may proceed directly to Counter 3 after consultation.',
                'severity' => 'info',
                'is_active' => true,
                'starts_at' => now()->subHours(2),
                'ends_at' => now()->addDays(7),
            ],
            [
                'title' => 'Dengue & Fever Screening Priority Active',
                'body' => 'Patients experiencing high fever or breathing difficulty should notify the triage nurse immediately.',
                'severity' => 'urgent',
                'is_active' => true,
                'starts_at' => now()->subHour(),
                'ends_at' => now()->addDays(3),
            ],
            [
                'title' => 'Scheduled Network Maintenance Completed',
                'body' => 'Routine clinic queue server maintenance has concluded. Normal waiting times have resumed.',
                'severity' => 'warning',
                'is_active' => true,
                'starts_at' => now()->subDays(5),
                'ends_at' => now()->subDay(),
            ],
        ];

        foreach ($announcements as $item) {
            Announcement::query()->updateOrCreate(
                [
                    'clinic_id' => $clinic->id,
                    'title' => $item['title'],
                ],
                [
                    'created_by_user_id' => $author?->id,
                    'body' => $item['body'],
                    'severity' => $item['severity'],
                    'is_active' => $item['is_active'],
                    'starts_at' => $item['starts_at'],
                    'ends_at' => $item['ends_at'],
                ],
            );
        }

        $sampleFeedback = [
            ['rating' => 5, 'comment' => 'Very smooth check-in process and polite nurses at the counter.'],
            ['rating' => 5, 'comment' => 'Loved waiting nearby instead of crowding the waiting room.'],
            ['rating' => 4, 'comment' => 'Doctor explained my medication clearly. Queue estimate was accurate.'],
            ['rating' => 4, 'comment' => 'Clean waiting area and helpful triage staff.'],
            ['rating' => 3, 'comment' => 'Slightly busy during morning peak, but the live tracker helped a lot.'],
        ];

        $completedTickets = QueueTicket::query()
            ->where('clinic_id', $clinic->id)
            ->where('state', TicketState::Completed->value)
            ->doesntHave('feedback')
            ->orderBy('id')
            ->get();

        $createdFeedbackCount = 0;

        foreach ($completedTickets as $index => $ticket) {
            $sample = $sampleFeedback[$index % count($sampleFeedback)];

            Feedback::query()->create([
                'ticket_id' => $ticket->id,
                'rating' => $sample['rating'],
                'comment' => $sample['comment'],
            ]);

            $createdFeedbackCount++;
        }

        $this->command?->info(
            "Seeded 3 announcements and {$createdFeedbackCount} feedback entries for {$clinic->name}."
        );
    }
}
