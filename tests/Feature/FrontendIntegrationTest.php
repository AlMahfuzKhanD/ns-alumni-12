<?php

namespace Tests\Feature;

use App\Models\CharityProject;
use App\Models\Member;
use App\Models\MonthlyChada;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FrontendIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_register_approve_collect_receipt_and_donate_journey_updates_live_dashboards(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'full_name' => 'Journey Member', 'phone' => '01700000801',
            'password' => 'SecurePass1!', 'password_confirmation' => 'SecurePass1!',
            'batch_year' => 2012, 'address' => 'Dhaka',
        ])->assertCreated();
        $member = Member::firstOrFail();
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $treasurer = User::factory()->create();
        $treasurer->assignRole('Treasurer');
        $this->actingAs($admin)->getJson('/api/v1/dashboard/admin')->assertOk()->assertJsonPath('pending_members', 1);
        $this->postJson("/api/v1/members/{$member->id}/approve")->assertOk();
        $this->getJson('/api/v1/dashboard/admin')->assertJsonPath('active_members', 1)->assertJsonPath('pending_members', 0);
        $this->getJson('/api/v1/public/overview')->assertJsonPath('active_members', 1);

        $this->actingAs($treasurer)->putJson('/api/v1/chada-settings', ['year' => now()->year, 'monthly_amount' => '100.00'])->assertOk();
        $this->postJson('/api/v1/chadas/generate', ['year' => now()->year, 'month' => now()->month])->assertOk();
        $due = MonthlyChada::where('member_id', $member->id)->firstOrFail();
        $this->getJson('/api/v1/dashboard/treasurer')->assertJsonPath('outstanding_chada', 100);
        $payment = $this->postJson('/api/v1/chada-payments', [
            'monthly_chada_id' => $due->id, 'amount' => '100.00', 'payment_method' => 'cash',
        ])->assertCreated()->json();
        $this->assertNotEmpty($payment['receipt_no']);

        $user = $member->user;
        $this->actingAs($user)->getJson('/api/v1/dashboard/member')->assertOk()->assertJsonPath('due_total', 0)->assertJsonPath('paid_total', 100)->assertJsonPath('payments.0.receipt_no', $payment['receipt_no']);
        $this->getJson('/api/v1/chada-payments/'.$payment['id'])->assertJsonPath('receipt_no', $payment['receipt_no']);

        $projectId = $this->actingAs($admin)->postJson('/api/v1/projects', [
            'title' => 'Teacher aid', 'project_type' => 'Medical', 'beneficiary_name' => 'Teacher',
            'beneficiary_type' => 'teacher', 'target_amount' => '500.00',
            'short_description' => 'Support', 'full_description' => 'Treatment support',
            'start_date' => today()->toDateString(), 'visibility' => 'public',
        ])->assertCreated()->json('id');
        $this->postJson("/api/v1/projects/{$projectId}/submit")->assertOk();
        $this->postJson("/api/v1/projects/{$projectId}/approve")->assertOk();
        $slug = CharityProject::findOrFail($projectId)->slug;
        $donationId = $this->actingAs($user)->postJson('/api/v1/public/projects/'.$slug.'/donations', [
            'donor_name' => 'Journey Member', 'donor_phone' => '01700000801',
            'amount' => '50.00', 'payment_method' => 'cash', 'visibility' => 'public',
        ])->assertCreated()->json('id');
        $this->getJson('/api/v1/dashboard/member')->assertJsonPath('verified_donation_total', 0);
        $this->actingAs($admin)->postJson("/api/v1/donations/{$donationId}/verify")->assertOk();
        $this->actingAs($user)->getJson('/api/v1/dashboard/member')->assertJsonPath('verified_donation_total', 50)->assertJsonPath('donations.0.status', 'verified');
        $this->getJson('/api/v1/public/overview')->assertJsonPath('verified_donations', 50)->assertJsonPath('running_projects', 1);
    }

    public function test_contact_form_persists_for_staff_and_dashboards_enforce_roles(): void
    {
        $this->postJson('/api/v1/public/contact', [
            'name' => 'Visitor', 'phone' => '01700000802', 'subject' => 'Question', 'message' => 'Please call me.',
        ])->assertCreated();
        $member = User::factory()->create();
        $member->assignRole('Member');
        Member::create(['user_id' => $member->id, 'full_name' => 'Viewer', 'phone' => '01700000803', 'batch_year' => 2012, 'membership_status' => 'active']);
        $this->actingAs($member)->getJson('/api/v1/contact-messages')->assertForbidden();
        $this->getJson('/api/v1/dashboard/admin')->assertForbidden();
        $this->getJson('/api/v1/dashboard/treasurer')->assertForbidden();
        $this->getJson('/api/v1/dashboard/member')->assertOk()->assertJsonMissingPath('pending_members');
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $id = $this->actingAs($admin)->getJson('/api/v1/contact-messages')->assertOk()->assertJsonPath('data.0.subject', 'Question')->json('data.0.id');
        $this->patchJson('/api/v1/contact-messages/'.$id.'/read')->assertOk()->assertJsonPath('id', $id);
    }
}
