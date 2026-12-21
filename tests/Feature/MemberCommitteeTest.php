<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Member;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class MemberCommitteeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->withHeaders(['Accept' => 'application/json', 'Referer' => 'http://localhost/']);
    }

    public function test_admin_approves_pending_member_and_member_can_then_login(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'full_name' => 'New Alumni', 'phone' => '01700000101',
            'password' => 'SecurePass1!', 'password_confirmation' => 'SecurePass1!',
            'batch_year' => 2012, 'address' => 'Dhaka',
        ])->assertCreated();
        $member = Member::firstOrFail();

        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $this->actingAs($admin)->postJson("/api/v1/members/{$member->id}/approve")
            ->assertOk()->assertJsonPath('membership_status', 'active')
            ->assertJsonPath('member_code', 'NS12-0001');

        $this->assertTrue($member->user->fresh()->status);
        $this->assertSame(1, ActivityLog::where('action', 'approved')->count());
        $this->postJson("/api/v1/members/{$member->id}/approve")->assertStatus(409);

        $this->postJson('/api/v1/auth/logout')->assertOk();
        Auth::forgetGuards();
        $this->postJson('/api/v1/auth/login', [
            'identifier' => '01700000101', 'password' => 'SecurePass1!',
        ])->assertOk()->assertJsonPath('user.member.member_code', 'NS12-0001');
    }

    public function test_rejection_is_recorded_and_account_stays_disabled(): void
    {
        $user = User::factory()->create(['status' => false, 'phone' => '01700000102']);
        $user->assignRole('Member');
        $member = Member::create([
            'user_id' => $user->id, 'full_name' => 'Applicant', 'phone' => $user->phone,
            'batch_year' => 2012, 'membership_status' => 'pending',
        ]);
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $this->actingAs($admin)->postJson("/api/v1/members/{$member->id}/reject", ['reason' => 'Could not verify batch record'])
            ->assertOk()->assertJsonPath('membership_status', 'inactive')
            ->assertJsonPath('rejection_reason', 'Could not verify batch record');
        $this->assertFalse($user->fresh()->status);
        $this->assertNull($member->fresh()->member_code);
        $this->patchJson("/api/v1/members/{$member->id}/status", ['status' => 'active'])->assertStatus(409);
    }

    public function test_member_cannot_approve_and_can_only_edit_own_safe_profile_fields(): void
    {
        $user = User::factory()->create(['phone' => '01700000103']);
        $user->assignRole('Member');
        $member = Member::create([
            'user_id' => $user->id, 'full_name' => $user->name, 'phone' => $user->phone,
            'batch_year' => 2012, 'membership_status' => 'active',
        ]);

        $this->actingAs($user)->postJson("/api/v1/members/{$member->id}/approve")->assertForbidden();
        $this->putJson('/api/v1/auth/profile', ['profession' => 'Engineer', 'membership_status' => 'suspended'])
            ->assertOk()->assertJsonPath('profession', 'Engineer')
            ->assertJsonPath('membership_status', 'active');
        $this->assertSame('active', $member->fresh()->membership_status);
        $this->getJson("/api/v1/members/{$member->id}")->assertForbidden();
    }

    public function test_admin_creates_member_and_directory_filters_and_hides_address(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $this->actingAs($admin)->postJson('/api/v1/members', [
            'full_name' => 'Rina Akter', 'phone' => '01700000104',
            'email' => 'rina@example.test', 'password' => 'SecurePass1!',
            'password_confirmation' => 'SecurePass1!', 'batch_year' => 2012,
            'address' => 'Private Address', 'blood_group' => 'O+',
        ])->assertCreated()->assertJsonPath('member_code', 'NS12-0001');

        $response = $this->getJson('/api/v1/members?search=Rina&blood_group=O%2B');
        $response->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.full_name', 'Rina Akter')
            ->assertDontSee('Private Address');
        $this->getJson('/api/v1/members?blood_group=B%2B')->assertJsonCount(0, 'data');
    }

    public function test_committee_assignment_grants_and_revokes_derived_role_and_public_data_is_limited(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        $user = User::factory()->create(['phone' => '01700000105']);
        $user->assignRole('Member');
        $member = Member::create([
            'user_id' => $user->id, 'full_name' => 'Treasurer Candidate',
            'phone' => $user->phone, 'batch_year' => 2012,
            'address' => 'Private Address', 'membership_status' => 'active',
        ]);

        $committeeId = $this->actingAs($admin)->postJson('/api/v1/committees', [
            'committee_name' => 'Executive 2026', 'committee_type' => 'executive',
            'start_date' => today()->toDateString(),
        ])->assertCreated()->json('id');

        $assignmentId = $this->postJson("/api/v1/committees/{$committeeId}/assignments", [
            'member_id' => $member->id, 'designation' => 'Treasurer', 'serial' => 1,
        ])->assertCreated()->json('id');
        $this->assertTrue($user->fresh()->hasRole('Treasurer'));
        $this->assertTrue($user->fresh()->hasRole('Committee Member'));

        $this->getJson('/api/v1/public/committees')->assertOk()
            ->assertJsonPath('0.assignments.0.member.full_name', 'Treasurer Candidate')
            ->assertDontSee('Private Address')
            ->assertDontSee('01700000105');

        $this->deleteJson("/api/v1/committee-assignments/{$assignmentId}")->assertOk();
        $this->assertFalse($user->fresh()->hasRole('Treasurer'));
        $this->assertFalse($user->fresh()->hasRole('Committee Member'));
        $this->assertTrue($user->fresh()->hasRole('Member'));
    }

    public function test_admin_cannot_grant_treasurer_designation(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $user = User::factory()->create(['phone' => '01700000106']);
        $user->assignRole('Member');
        $member = Member::create([
            'user_id' => $user->id, 'full_name' => 'Candidate', 'phone' => $user->phone,
            'batch_year' => 2012, 'membership_status' => 'active',
        ]);
        $committeeId = $this->actingAs($admin)->postJson('/api/v1/committees', [
            'committee_name' => 'Executive 2026', 'committee_type' => 'executive',
            'start_date' => today()->toDateString(),
        ])->assertCreated()->json('id');

        $this->postJson("/api/v1/committees/{$committeeId}/assignments", [
            'member_id' => $member->id, 'designation' => 'Treasurer',
        ])->assertForbidden();
        $this->assertFalse($user->fresh()->hasRole('Treasurer'));
    }

    public function test_member_edits_keep_login_identity_in_sync_and_status_disables_access(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $user = User::factory()->create(['phone' => '01700000107']);
        $user->assignRole('Member');
        $member = Member::create([
            'user_id' => $user->id, 'full_name' => 'Original Name', 'phone' => $user->phone,
            'batch_year' => 2012, 'membership_status' => 'active',
        ]);

        $this->actingAs($admin)->putJson("/api/v1/members/{$member->id}", [
            'full_name' => 'Updated Name', 'phone' => '01700000108', 'email' => 'updated@example.test',
        ])->assertOk()->assertJsonPath('full_name', 'Updated Name');
        $this->assertSame('Updated Name', $user->fresh()->name);
        $this->assertSame('01700000108', $user->fresh()->phone);
        $this->assertSame('updated@example.test', $user->fresh()->email);

        $this->patchJson("/api/v1/members/{$member->id}/status", ['status' => 'suspended'])
            ->assertOk()->assertJsonPath('membership_status', 'suspended');
        $this->assertFalse($user->fresh()->status);
    }

    public function test_committee_dates_are_validated_and_archiving_revokes_derived_roles(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        $user = User::factory()->create(['phone' => '01700000109']);
        $user->assignRole('Member');
        $member = Member::create([
            'user_id' => $user->id, 'full_name' => 'Committee Member', 'phone' => $user->phone,
            'batch_year' => 2012, 'membership_status' => 'active',
        ]);
        $committeeId = $this->actingAs($admin)->postJson('/api/v1/committees', [
            'committee_name' => 'Current term', 'committee_type' => 'executive',
            'start_date' => today()->toDateString(),
        ])->assertCreated()->json('id');
        $this->postJson("/api/v1/committees/{$committeeId}/assignments", [
            'member_id' => $member->id, 'designation' => 'Secretary',
        ])->assertCreated();
        $this->assertTrue($user->fresh()->hasRole('Committee Member'));

        $this->putJson("/api/v1/committees/{$committeeId}", [
            'end_date' => today()->subDay()->toDateString(),
        ])->assertUnprocessable()->assertJsonValidationErrors('end_date');
        $this->deleteJson("/api/v1/committees/{$committeeId}")->assertOk();
        $this->assertFalse($user->fresh()->hasRole('Committee Member'));
        $this->getJson('/api/v1/public/committees')->assertJsonCount(0);
    }
}
