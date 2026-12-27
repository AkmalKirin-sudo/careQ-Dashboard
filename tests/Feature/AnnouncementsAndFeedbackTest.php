<?php

namespace Tests\Feature;

use App\Enums\TicketState;
use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\Clinic;
use App\Models\Feedback;
use App\Models\Patient;
use App\Models\QueueTicket;
use App\Models\User;
use Database\Seeders\ClinicDemoSeeder;
use Database\Seeders\SupportingModulesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class AnnouncementsAndFeedbackTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private Clinic $otherClinic;

    private User $admin;

    private User $staff;

    private User $doctor;

    private User $otherStaff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Clinic::factory()->create(['name' => 'Klinik Kesihatan Jasin', 'code' => 'KKJ']);
        $this->otherClinic = Clinic::factory()->create(['name' => 'Klinik Kesihatan Merlimau', 'code' => 'KKM']);

        $this->admin = User::factory()->create([
            'clinic_id' => $this->clinic->id,
            'role' => UserRole::Admin,
            'name' => 'Admin Aina',
            'email' => 'admin-test@careq.test',
        ]);

        $this->staff = User::factory()->create([
            'clinic_id' => $this->clinic->id,
            'role' => UserRole::Staff,
            'name' => 'Staff Hafiz',
            'email' => 'staff-test@careq.test',
        ]);

        $this->doctor = User::factory()->create([
            'clinic_id' => $this->clinic->id,
            'role' => UserRole::Doctor,
            'name' => 'Dr. Farah',
            'email' => 'doctor-test@careq.test',
        ]);

        $this->otherStaff = User::factory()->create([
            'clinic_id' => $this->otherClinic->id,
            'role' => UserRole::Staff,
            'name' => 'Staff Merlimau',
            'email' => 'merlimau-staff@careq.test',
        ]);
    }

    public function test_unauthenticated_users_cannot_access_announcements_or_feedback_routes(): void
    {
        $announcement = Announcement::factory()->for($this->clinic)->create();

        $this->get('/announcements')->assertRedirect('/login');
        $this->get('/announcements/create')->assertRedirect('/login');
        $this->post('/announcements', [])->assertRedirect('/login');
        $this->get("/announcements/{$announcement->id}/edit")->assertRedirect('/login');
        $this->put("/announcements/{$announcement->id}", [])->assertRedirect('/login');
        $this->delete("/announcements/{$announcement->id}")->assertRedirect('/login');
        $this->patch("/announcements/{$announcement->id}/toggle")->assertRedirect('/login');
        $this->get('/feedback')->assertRedirect('/login');
        $this->get('/feedback/export')->assertRedirect('/login');
    }

    public function test_doctor_role_is_denied_access_to_announcements_and_feedback_analytics(): void
    {
        $announcement = Announcement::factory()->for($this->clinic)->create();

        $this->actingAs($this->doctor)->get('/announcements')->assertForbidden();
        $this->actingAs($this->doctor)->get('/announcements/create')->assertForbidden();
        $this->actingAs($this->doctor)->post('/announcements', [
            'title' => 'Blocked Notice',
            'body' => 'Doctor cannot post announcements.',
            'severity' => 'info',
            'is_active' => true,
        ])->assertForbidden();
        $this->actingAs($this->doctor)->get("/announcements/{$announcement->id}/edit")->assertForbidden();
        $this->actingAs($this->doctor)->put("/announcements/{$announcement->id}", [
            'title' => 'Updated',
            'body' => 'Updated body',
            'severity' => 'warning',
            'is_active' => true,
        ])->assertForbidden();
        $this->actingAs($this->doctor)->patch("/announcements/{$announcement->id}/toggle")->assertForbidden();
        $this->actingAs($this->doctor)->delete("/announcements/{$announcement->id}")->assertForbidden();

        $this->actingAs($this->doctor)->get('/feedback')->assertForbidden();
        $this->actingAs($this->doctor)->get('/feedback/export')->assertForbidden();

        // Sidebar links are hidden for doctors on dashboard.
        $dashboard = $this->actingAs($this->doctor)->get('/dashboard');
        $dashboard->assertOk();
        $dashboard->assertDontSee(route('announcements.index'));
        $dashboard->assertDontSee(route('feedback.index'));
    }

    public function test_admin_and_staff_can_perform_full_crud_and_toggle_on_announcements(): void
    {
        // Sidebar links are visible to admin and staff.
        $this->actingAs($this->staff)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee(route('announcements.index'))
            ->assertSee(route('feedback.index'));

        // Staff creates an announcement.
        $storeResponse = $this->actingAs($this->staff)->post('/announcements', [
            'title' => 'Pharmacy Counter Notice',
            'body' => 'Counter 2 is open for express refills.',
            'severity' => 'warning',
            'is_active' => '1',
            'starts_at' => '2026-12-27T08:00',
            'ends_at' => '2026-12-28T17:00',
        ]);

        $storeResponse->assertRedirect(route('announcements.index'));
        $storeResponse->assertSessionHas('status');

        $announcement = Announcement::query()->where('title', 'Pharmacy Counter Notice')->firstOrFail();
        $this->assertSame($this->clinic->id, $announcement->clinic_id);
        $this->assertSame($this->staff->id, $announcement->created_by_user_id);
        $this->assertTrue($announcement->is_active);

        // Index displays announcement and supports search + filters.
        $this->actingAs($this->staff)
            ->get('/announcements?q=Pharmacy&severity=warning')
            ->assertOk()
            ->assertSee('Pharmacy Counter Notice');

        // Admin edits and updates the announcement.
        $this->actingAs($this->admin)
            ->get("/announcements/{$announcement->id}/edit")
            ->assertOk()
            ->assertSee('Pharmacy Counter Notice');

        $updateResponse = $this->actingAs($this->admin)->put("/announcements/{$announcement->id}", [
            'title' => 'Updated Pharmacy Notice',
            'body' => 'Counter 2 and Counter 3 are now open.',
            'severity' => 'urgent',
            'is_active' => '1',
            'starts_at' => '2026-12-27T08:00',
            'ends_at' => '2026-12-29T17:00',
        ]);

        $updateResponse->assertRedirect(route('announcements.index'));
        $announcement->refresh();
        $this->assertSame('Updated Pharmacy Notice', $announcement->title);
        $this->assertSame('urgent', $announcement->severity);

        // Toggle flips is_active without opening edit form.
        $this->actingAs($this->staff)
            ->patch("/announcements/{$announcement->id}/toggle")
            ->assertRedirect(route('announcements.index'));

        $this->assertFalse($announcement->fresh()->is_active);
        $this->assertSame('inactive', $announcement->fresh()->computed_status);

        // Toggle back to active.
        $this->actingAs($this->admin)
            ->patch("/announcements/{$announcement->id}/toggle")
            ->assertRedirect(route('announcements.index'));

        $this->assertTrue($announcement->fresh()->is_active);

        // Validation rejects ends_at before starts_at.
        $this->actingAs($this->staff)->post('/announcements', [
            'title' => 'Invalid Window',
            'body' => 'End before start.',
            'severity' => 'info',
            'starts_at' => '2026-12-28T10:00',
            'ends_at' => '2026-12-27T10:00',
        ])->assertSessionHasErrors('ends_at');

        // Delete announcement.
        $this->actingAs($this->admin)
            ->delete("/announcements/{$announcement->id}")
            ->assertRedirect(route('announcements.index'));

        $this->assertDatabaseMissing('announcements', ['id' => $announcement->id]);
    }

    public function test_cross_clinic_announcement_access_is_blocked(): void
    {
        $foreignAnnouncement = Announcement::factory()
            ->for($this->otherClinic)
            ->create([
                'created_by_user_id' => $this->otherStaff->id,
                'title' => 'Merlimau Private Notice',
            ]);

        $this->actingAs($this->staff)
            ->get('/announcements')
            ->assertOk()
            ->assertDontSee('Merlimau Private Notice');

        $this->actingAs($this->staff)->get("/announcements/{$foreignAnnouncement->id}/edit")->assertForbidden();
        $this->actingAs($this->staff)->put("/announcements/{$foreignAnnouncement->id}", [
            'title' => 'Hijacked',
            'body' => 'Should fail',
            'severity' => 'urgent',
            'is_active' => true,
        ])->assertForbidden();
        $this->actingAs($this->staff)->patch("/announcements/{$foreignAnnouncement->id}/toggle")->assertForbidden();
        $this->actingAs($this->staff)->delete("/announcements/{$foreignAnnouncement->id}")->assertForbidden();

        $this->assertDatabaseHas('announcements', [
            'id' => $foreignAnnouncement->id,
            'title' => 'Merlimau Private Notice',
        ]);
    }

    public function test_public_pwa_announcements_endpoint_filters_schedule_orders_by_severity_and_omits_staff_pii(): void
    {
        $now = now();

        // Active info (created earlier)
        $info = Announcement::factory()->for($this->clinic)->create([
            'created_by_user_id' => $this->admin->id,
            'title' => 'Info Notice',
            'body' => 'General clinic info.',
            'severity' => 'info',
            'is_active' => true,
            'starts_at' => null,
            'ends_at' => null,
            'created_at' => $now->copy()->subMinutes(10),
        ]);

        // Active warning
        $warning = Announcement::factory()->for($this->clinic)->create([
            'created_by_user_id' => $this->staff->id,
            'title' => 'Warning Notice',
            'body' => 'Expect minor delay.',
            'severity' => 'warning',
            'is_active' => true,
            'starts_at' => $now->copy()->subHour(),
            'ends_at' => $now->copy()->addHour(),
            'created_at' => $now->copy()->subMinutes(20),
        ]);

        // Active urgent
        $urgent = Announcement::factory()->for($this->clinic)->create([
            'created_by_user_id' => $this->admin->id,
            'title' => 'Urgent Notice',
            'body' => 'Emergency triage active.',
            'severity' => 'urgent',
            'is_active' => true,
            'starts_at' => $now->copy()->subMinutes(5),
            'ends_at' => $now->copy()->addHours(2),
            'created_at' => $now->copy()->subMinutes(30),
        ]);

        // Excluded: future scheduled
        Announcement::factory()->for($this->clinic)->scheduled()->create([
            'title' => 'Future Notice',
        ]);

        // Excluded: expired
        Announcement::factory()->for($this->clinic)->expired()->create([
            'title' => 'Expired Notice',
        ]);

        // Excluded: inactive
        Announcement::factory()->for($this->clinic)->inactive()->create([
            'title' => 'Inactive Notice',
        ]);

        // Excluded: different clinic
        Announcement::factory()->for($this->otherClinic)->urgent()->create([
            'title' => 'Other Clinic Urgent',
        ]);

        $response = $this->getJson("/api/pwa/clinics/{$this->clinic->id}/announcements");

        $response->assertOk();
        $data = $response->json('data');

        $this->assertCount(3, $data);
        $this->assertSame([$urgent->id, $warning->id, $info->id], array_column($data, 'id'));
        $this->assertSame(['urgent', 'warning', 'info'], array_column($data, 'severity'));

        // Strictly only safe public fields are exposed (no created_by_user_id or staff email).
        foreach ($data as $item) {
            $this->assertSame(['id', 'title', 'body', 'severity', 'updated_at'], array_keys($item));
            $this->assertArrayNotHasKey('created_by_user_id', $item);
        }

        $response->assertDontSee('Future Notice');
        $response->assertDontSee('Expired Notice');
        $response->assertDontSee('Inactive Notice');
        $response->assertDontSee('Other Clinic Urgent');
        $response->assertDontSee($this->admin->email);
    }

    public function test_feedback_endpoint_enforces_ownership_fsm_state_validation_and_duplicate_guards(): void
    {
        $patient = Patient::factory()->create([
            'full_name' => 'Siti Aminah Secret',
            'phone_number' => '019-8887777',
            'session_token' => (string) Str::uuid(),
        ]);

        // 1. Unknown UUID -> 404
        $this->postJson('/api/pwa/tickets/non-existent-uuid/feedback', [
            'rating' => 5,
        ])->assertNotFound();

        // 2. Non-completed states -> 422 with exact guard message
        foreach ([TicketState::Scheduled, TicketState::Waiting, TicketState::Engaged, TicketState::Missed] as $state) {
            $ticket = QueueTicket::factory()
                ->for($this->clinic)
                ->for($patient)
                ->create(['state' => $state]);

            $response = $this->postJson(
                "/api/pwa/tickets/{$ticket->uuid}/feedback",
                [
                    'rating' => 5,
                    'comment' => 'Too early.',
                ],
                ['X-Session-Token' => $patient->session_token],
            );

            $response->assertStatus(422);
            $response->assertJsonPath(
                'message',
                'Feedback can only be submitted after your consultation is completed.',
            );
        }

        // Completed ticket for remaining guard tests
        $completedTicket = QueueTicket::factory()
            ->for($this->clinic)
            ->for($patient)
            ->create([
                'state' => TicketState::Completed,
                'completed_at' => now(),
            ]);

        // Status endpoint initially reports has_feedback = false
        $this->getJson("/api/pwa/tickets/{$completedTicket->uuid}")
            ->assertOk()
            ->assertJsonPath('has_feedback', false);

        // 3. Missing session_token -> 403
        $this->postJson("/api/pwa/tickets/{$completedTicket->uuid}/feedback", [
            'rating' => 5,
        ])->assertForbidden();

        // Wrong session_token -> 403
        $this->postJson(
            "/api/pwa/tickets/{$completedTicket->uuid}/feedback",
            ['rating' => 5],
            ['X-Session-Token' => (string) Str::uuid()],
        )->assertForbidden();

        // 4. Invalid ratings (0 and 6) -> 422
        $this->postJson(
            "/api/pwa/tickets/{$completedTicket->uuid}/feedback",
            ['rating' => 0],
            ['X-Session-Token' => $patient->session_token],
        )->assertStatus(422)->assertJsonValidationErrors('rating');

        $this->postJson(
            "/api/pwa/tickets/{$completedTicket->uuid}/feedback",
            ['rating' => 6],
            ['X-Session-Token' => $patient->session_token],
        )->assertStatus(422)->assertJsonValidationErrors('rating');

        // 5. Valid submission -> 201 (zero PII returned)
        $validResponse = $this->postJson(
            "/api/pwa/tickets/{$completedTicket->uuid}/feedback",
            [
                'rating' => 5,
                'comment' => '  Fast and friendly service!  ',
            ],
            ['X-Session-Token' => $patient->session_token],
        );

        $validResponse->assertCreated();
        $validResponse->assertJsonPath('message', 'Thank you for your feedback.');
        $validResponse->assertJsonStructure(['message', 'submitted_at']);
        $validResponse->assertDontSee($patient->full_name);
        $validResponse->assertDontSee($patient->phone_number);
        $validResponse->assertDontSee($completedTicket->ticket_number);

        $this->assertDatabaseHas('feedbacks', [
            'ticket_id' => $completedTicket->id,
            'rating' => 5,
            'comment' => 'Fast and friendly service!',
        ]);

        // Status endpoint now reports has_feedback = true
        $this->getJson("/api/pwa/tickets/{$completedTicket->uuid}")
            ->assertOk()
            ->assertJsonPath('has_feedback', true);

        // 6. Duplicate submission for same ticket -> 409
        $duplicateResponse = $this->postJson("/api/pwa/tickets/{$completedTicket->uuid}/feedback", [
            'session_token' => $patient->session_token,
            'rating' => 4,
            'comment' => 'Second try.',
        ]);

        $duplicateResponse->assertStatus(409);
        $duplicateResponse->assertJsonPath('message', 'Feedback has already been submitted for this visit.');
        $this->assertDatabaseCount('feedbacks', 1);
    }

    public function test_feedback_analytics_aggregations_anonymity_date_filtering_and_csv_formula_neutralization(): void
    {
        $inRangeTime = Carbon::parse('2026-12-20 10:00:00', 'Asia/Kuala_Lumpur')->utc();
        $outOfRangeTime = Carbon::parse('2026-10-01 10:00:00', 'Asia/Kuala_Lumpur')->utc();

        $patient1 = Patient::factory()->create([
            'full_name' => 'Secret Patient One',
            'phone_number' => '012-9991111',
        ]);
        $patient2 = Patient::factory()->create([
            'full_name' => 'Secret Patient Two',
            'phone_number' => '013-8882222',
        ]);
        $patient3 = Patient::factory()->create([
            'full_name' => 'Secret Patient Three',
            'phone_number' => '014-7773333',
        ]);

        // 4 completed tickets in range for our clinic (3 rated, 1 unrated => 75.0% response rate)
        $ticket1 = QueueTicket::factory()->for($this->clinic)->for($patient1)->create([
            'ticket_number' => 'A-901',
            'state' => TicketState::Completed,
            'completed_at' => $inRangeTime,
            'created_at' => $inRangeTime,
        ]);
        $ticket2 = QueueTicket::factory()->for($this->clinic)->for($patient2)->create([
            'ticket_number' => 'A-902',
            'state' => TicketState::Completed,
            'completed_at' => $inRangeTime,
            'created_at' => $inRangeTime,
        ]);
        $ticket3 = QueueTicket::factory()->for($this->clinic)->for($patient3)->create([
            'ticket_number' => 'A-903',
            'state' => TicketState::Completed,
            'completed_at' => $inRangeTime,
            'created_at' => $inRangeTime,
        ]);
        QueueTicket::factory()->for($this->clinic)->create([
            'ticket_number' => 'A-904',
            'state' => TicketState::Completed,
            'completed_at' => $inRangeTime,
            'created_at' => $inRangeTime,
        ]);

        // Ratings: 5, 5, 2 => COUNT = 3, AVG = 4.00
        Feedback::factory()->for($ticket1, 'ticket')->create([
            'rating' => 5,
            'comment' => '=SUM(A1:A5) Great doctor!',
            'created_at' => $inRangeTime,
            'updated_at' => $inRangeTime,
        ]);
        Feedback::factory()->for($ticket2, 'ticket')->create([
            'rating' => 5,
            'comment' => '+cmd|calc Helpful nurses',
            'created_at' => $inRangeTime->copy()->addMinutes(5),
            'updated_at' => $inRangeTime->copy()->addMinutes(5),
        ]);
        Feedback::factory()->for($ticket3, 'ticket')->create([
            'rating' => 2,
            'comment' => '@IMPORT("evil") Long wait',
            'created_at' => $inRangeTime->copy()->addMinutes(10),
            'updated_at' => $inRangeTime->copy()->addMinutes(10),
        ]);

        // Out-of-range feedback for same clinic (must be excluded by date filter)
        $oldTicket = QueueTicket::factory()->for($this->clinic)->create([
            'state' => TicketState::Completed,
            'completed_at' => $outOfRangeTime,
            'created_at' => $outOfRangeTime,
        ]);
        Feedback::factory()->for($oldTicket, 'ticket')->create([
            'rating' => 1,
            'comment' => 'Old out-of-range feedback',
            'created_at' => $outOfRangeTime,
            'updated_at' => $outOfRangeTime,
        ]);

        // Other clinic feedback in same date range (must be excluded by clinic join scope)
        $foreignTicket = QueueTicket::factory()->for($this->otherClinic)->create([
            'state' => TicketState::Completed,
            'completed_at' => $inRangeTime,
            'created_at' => $inRangeTime,
        ]);
        Feedback::factory()->for($foreignTicket, 'ticket')->create([
            'rating' => 1,
            'comment' => 'Foreign clinic feedback',
            'created_at' => $inRangeTime,
            'updated_at' => $inRangeTime,
        ]);

        $analyticsResponse = $this->actingAs($this->staff)
            ->get('/feedback?from=2026-12-01&to=2026-12-31');

        $analyticsResponse->assertOk();
        $analyticsResponse->assertViewHas('totalResponses', 3);
        $analyticsResponse->assertViewHas('averageRating', 4.0);
        $analyticsResponse->assertViewHas('totalCompleted', 4);
        $analyticsResponse->assertViewHas('responseRate', 75.0);

        $distribution = $analyticsResponse->viewData('distribution');
        $this->assertSame([
            ['rating' => 5, 'count' => 2, 'percentage' => 66.7],
            ['rating' => 4, 'count' => 0, 'percentage' => 0.0],
            ['rating' => 3, 'count' => 0, 'percentage' => 0.0],
            ['rating' => 2, 'count' => 1, 'percentage' => 33.3],
            ['rating' => 1, 'count' => 0, 'percentage' => 0.0],
        ], $distribution);

        // Strict anonymity: no patient names, phone numbers, or ticket numbers in analytics HTML.
        $analyticsResponse->assertDontSee('Secret Patient One');
        $analyticsResponse->assertDontSee('012-9991111');
        $analyticsResponse->assertDontSee('A-901');
        $analyticsResponse->assertDontSee('Old out-of-range feedback');
        $analyticsResponse->assertDontSee('Foreign clinic feedback');
        $analyticsResponse->assertSee('Great doctor!');

        // Rating filter shows only matching star comments.
        $filteredHtml = $this->actingAs($this->admin)
            ->get('/feedback?from=2026-12-01&to=2026-12-31&rating=2');

        $filteredHtml->assertOk();
        $filteredHtml->assertSee('Long wait');
        $filteredHtml->assertDontSee('Great doctor!');

        // CSV export: verifies headers, filename, anonymity, clinic/date scope, and formula neutralization.
        $csvResponse = $this->actingAs($this->staff)
            ->get('/feedback/export?from=2026-12-01&to=2026-12-31');

        $csvResponse->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('Content-Type'));
        $this->assertMatchesRegularExpression(
            '/careq-feedback-\d{4}-\d{2}-\d{2}\.csv/',
            (string) $csvResponse->headers->get('Content-Disposition'),
        );

        $csvContent = $csvResponse->streamedContent();

        $this->assertStringContainsString('submitted_at,rating,comment', $csvContent);
        $this->assertStringContainsString("'=SUM(A1:A5) Great doctor!", $csvContent);
        $this->assertStringContainsString("'+cmd|calc Helpful nurses", $csvContent);
        $this->assertStringContainsString("'@IMPORT(\"\"evil\"\") Long wait", $csvContent);

        // Zero PII and strict scoping in CSV export.
        $this->assertStringNotContainsString('Secret Patient One', $csvContent);
        $this->assertStringNotContainsString('012-9991111', $csvContent);
        $this->assertStringNotContainsString('A-901', $csvContent);
        $this->assertStringNotContainsString('Old out-of-range feedback', $csvContent);
        $this->assertStringNotContainsString('Foreign clinic feedback', $csvContent);
    }

    public function test_supporting_modules_seeder_populates_sample_announcements_and_feedback(): void
    {
        $this->seed(ClinicDemoSeeder::class);
        $this->seed(SupportingModulesSeeder::class);

        $clinic = Clinic::query()->where('code', 'KKJ')->firstOrFail();

        $this->assertSame(3, Announcement::query()->where('clinic_id', $clinic->id)->count());
        $this->assertSame(2, Announcement::query()->where('clinic_id', $clinic->id)->currentlyActive()->count());
        $this->assertGreaterThan(0, Feedback::query()->count());
    }
}
