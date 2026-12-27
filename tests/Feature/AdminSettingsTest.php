<?php

namespace Tests\Feature;

use App\Enums\TicketState;
use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\ConsultationRoom;
use App\Models\QueueTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private Clinic $otherClinic;

    private User $admin;

    private User $staff;

    private User $doctor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Clinic::factory()->create([
            'name' => 'Klinik Kesihatan Jasin',
            'code' => 'KKJ',
            'latitude' => 2.3100000,
            'longitude' => 102.4300000,
            'outer_radius_m' => 5000,
            'inner_radius_m' => 100,
            'moh_wait_target_mins' => 60,
        ]);

        $this->otherClinic = Clinic::factory()->create([
            'name' => 'Klinik Kesihatan Merlimau',
            'code' => 'KKM',
        ]);

        $this->admin = User::factory()->create([
            'clinic_id' => $this->clinic->id,
            'role' => UserRole::Admin,
        ]);

        $this->staff = User::factory()->create([
            'clinic_id' => $this->clinic->id,
            'role' => UserRole::Staff,
        ]);

        $this->doctor = User::factory()->create([
            'clinic_id' => $this->clinic->id,
            'role' => UserRole::Doctor,
        ]);
    }

    public function test_non_admin_roles_and_guests_cannot_mutate_clinic_settings_or_rooms(): void
    {
        $room = ConsultationRoom::factory()->for($this->clinic)->create(['room_number' => 'Room 1']);

        // Guests redirected to login
        $this->get('/admin/settings')->assertRedirect('/login');
        $this->put('/admin/settings/clinic', [])->assertRedirect('/login');
        $this->post('/admin/settings/rooms', [])->assertRedirect('/login');
        $this->put("/admin/settings/rooms/{$room->id}", [])->assertRedirect('/login');
        $this->delete("/admin/settings/rooms/{$room->id}")->assertRedirect('/login');

        // Staff and Doctor receive 403 Forbidden
        foreach ([$this->staff, $this->doctor] as $user) {
            $this->actingAs($user)->get('/admin/settings')->assertForbidden();
            $this->actingAs($user)->put('/admin/settings/clinic', [
                'name' => 'Hijacked Clinic',
                'code' => 'HJK',
                'latitude' => 2.31,
                'longitude' => 102.43,
                'outer_radius_m' => 4000,
                'inner_radius_m' => 100,
                'moh_wait_target_mins' => 45,
            ])->assertForbidden();
            $this->actingAs($user)->post('/admin/settings/rooms', [
                'room_number' => 'Room 9',
            ])->assertForbidden();
            $this->actingAs($user)->put("/admin/settings/rooms/{$room->id}", [
                'room_number' => 'Room 99',
            ])->assertForbidden();
            $this->actingAs($user)->delete("/admin/settings/rooms/{$room->id}")->assertForbidden();
        }
    }

    public function test_admin_can_update_clinic_and_geofence_settings_with_validation(): void
    {
        // Rejects outer_radius_m <= inner_radius_m
        $this->actingAs($this->admin)->put('/admin/settings/clinic', [
            'name' => 'Klinik Kesihatan Jasin Updated',
            'code' => 'kkj-2',
            'latitude' => 2.3125000,
            'longitude' => 102.4350000,
            'outer_radius_m' => 200,
            'inner_radius_m' => 250,
            'moh_wait_target_mins' => 45,
        ])->assertSessionHasErrors('outer_radius_m');

        // Rejects duplicate clinic code owned by another clinic
        $this->actingAs($this->admin)->put('/admin/settings/clinic', [
            'name' => 'Klinik Kesihatan Jasin Updated',
            'code' => 'KKM',
            'latitude' => 2.3125000,
            'longitude' => 102.4350000,
            'outer_radius_m' => 4500,
            'inner_radius_m' => 150,
            'moh_wait_target_mins' => 45,
        ])->assertSessionHasErrors('code');

        // Valid update succeeds
        $response = $this->actingAs($this->admin)->put('/admin/settings/clinic', [
            'name' => 'Klinik Kesihatan Jasin Utama',
            'code' => 'kkju',
            'latitude' => 2.3125000,
            'longitude' => 102.4350000,
            'outer_radius_m' => 4500,
            'inner_radius_m' => 150,
            'moh_wait_target_mins' => 45,
        ]);

        $response->assertRedirect(route('admin.settings'));
        $response->assertSessionHas('status');

        $this->clinic->refresh();
        $this->assertSame('Klinik Kesihatan Jasin Utama', $this->clinic->name);
        $this->assertSame('KKJU', $this->clinic->code);
        $this->assertSame(4500, $this->clinic->outer_radius_m);
        $this->assertSame(150, $this->clinic->inner_radius_m);
        $this->assertSame(45, $this->clinic->moh_wait_target_mins);
    }

    public function test_admin_can_add_edit_and_delete_available_consultation_rooms(): void
    {
        // Add room
        $this->actingAs($this->admin)->post('/admin/settings/rooms', [
            'room_number' => 'Room 5',
        ])->assertRedirect(route('admin.settings'))
            ->assertSessionHas('status');

        $room = ConsultationRoom::query()
            ->where('clinic_id', $this->clinic->id)
            ->where('room_number', 'Room 5')
            ->firstOrFail();

        $this->assertSame('available', $room->status);

        // Duplicate room name in same clinic is rejected
        $this->actingAs($this->admin)->post('/admin/settings/rooms', [
            'room_number' => 'Room 5',
        ])->assertSessionHasErrors('room_number');

        // Edit room
        $this->actingAs($this->admin)->put("/admin/settings/rooms/{$room->id}", [
            'room_number' => 'Room 5A',
        ])->assertRedirect(route('admin.settings'))
            ->assertSessionHas('status');

        $this->assertSame('Room 5A', $room->fresh()->room_number);

        // Delete available room succeeds
        $this->actingAs($this->admin)->delete("/admin/settings/rooms/{$room->id}")
            ->assertRedirect(route('admin.settings'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('consultation_rooms', ['id' => $room->id]);
    }

    public function test_occupied_or_engaged_rooms_cannot_be_deleted_and_cross_clinic_rooms_are_blocked(): void
    {
        $occupiedRoom = ConsultationRoom::factory()->for($this->clinic)->create([
            'room_number' => 'Room 1',
            'status' => 'occupied',
        ]);

        $engagedRoom = ConsultationRoom::factory()->for($this->clinic)->create([
            'room_number' => 'Room 2',
            'status' => 'available',
        ]);
        QueueTicket::factory()->for($this->clinic)->create([
            'room_id' => $engagedRoom->id,
            'state' => TicketState::Engaged,
        ]);

        $this->actingAs($this->admin)->delete("/admin/settings/rooms/{$occupiedRoom->id}")
            ->assertRedirect(route('admin.settings'))
            ->assertSessionHas('error');

        $this->actingAs($this->admin)->delete("/admin/settings/rooms/{$engagedRoom->id}")
            ->assertRedirect(route('admin.settings'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('consultation_rooms', ['id' => $occupiedRoom->id]);
        $this->assertDatabaseHas('consultation_rooms', ['id' => $engagedRoom->id]);

        // Cross-clinic room access is forbidden
        $foreignRoom = ConsultationRoom::factory()->for($this->otherClinic)->create([
            'room_number' => 'Merlimau 1',
        ]);

        $this->actingAs($this->admin)->put("/admin/settings/rooms/{$foreignRoom->id}", [
            'room_number' => 'Hijacked',
        ])->assertForbidden();

        $this->actingAs($this->admin)->delete("/admin/settings/rooms/{$foreignRoom->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('consultation_rooms', [
            'id' => $foreignRoom->id,
            'room_number' => 'Merlimau 1',
        ]);
    }
}
