<?php

namespace Tests\Feature;

use App\Models\CharityProject;
use App\Models\Donation;
use App\Models\FinancialTransaction;
use App\Models\Member;
use App\Models\ProjectExpense;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CharityWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function runningProject(User $admin): CharityProject
    {
        $id = $this->actingAs($admin)->postJson('/api/v1/projects', [
            'title' => 'Teacher treatment', 'project_type' => 'Teacher Support',
            'beneficiary_name' => 'Teacher A', 'beneficiary_type' => 'teacher',
            'target_amount' => '500.00', 'short_description' => 'Treatment fund',
            'full_description' => 'Verified treatment support', 'start_date' => today()->toDateString(),
            'visibility' => 'public',
        ])->assertCreated()->json('id');
        $project = CharityProject::findOrFail($id);
        $this->getJson('/api/v1/public/projects')->assertJsonCount(0, 'data');
        $this->postJson("/api/v1/projects/{$id}/approve")->assertStatus(409);
        $this->postJson("/api/v1/projects/{$id}/submit")->assertOk();
        $this->postJson("/api/v1/projects/{$id}/approve")->assertOk()->assertJsonPath('project_status', 'running');

        return $project->fresh();
    }

    public function test_project_approval_controls_public_visibility_and_completion(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $project = $this->runningProject($admin);
        $this->assertSame('NS12-PRJ-0001', $project->project_code);
        $this->getJson('/api/v1/public/projects')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/public/projects/'.$project->slug)->assertOk()->assertJsonPath('title', 'Teacher treatment');
        $pendingId = $this->postJson('/api/v1/public/projects/'.$project->slug.'/donations', [
            'donor_name' => 'Late Donor', 'donor_phone' => '01700000307', 'amount' => '10.00',
            'payment_method' => 'cash', 'visibility' => 'public',
        ])->assertCreated()->json('id');
        $this->postJson("/api/v1/projects/{$project->id}/complete", [
            'completion_report' => 'Treatment completed.',
        ])->assertStatus(409);
        $this->postJson("/api/v1/donations/{$pendingId}/reject", ['reason' => 'Unconfirmed payment'])->assertOk();
        $this->postJson("/api/v1/projects/{$project->id}/complete", [
            'completion_report' => 'Treatment completed and final bills recorded.',
        ])->assertOk()->assertJsonPath('project_status', 'completed');
        $this->getJson('/api/v1/public/projects/'.$project->slug)->assertOk();
        $this->deleteJson("/api/v1/projects/{$project->id}")->assertOk();
        $this->getJson('/api/v1/public/projects/'.$project->slug)->assertNotFound();
    }

    public function test_verified_donation_and_project_expense_create_matching_ledger_entries(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $project = $this->runningProject($admin);
        $donationId = $this->post('/api/v1/public/projects/'.$project->slug.'/donations', [
            'donor_name' => 'Guest Donor', 'donor_phone' => '01700000301',
            'amount' => '200.00', 'payment_method' => 'bkash', 'transaction_no' => 'DON-1',
            'visibility' => 'anonymous', 'payment_proof' => UploadedFile::fake()->image('donation.png'),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('status', 'pending')->json('id');
        $this->assertSame('0.00', $project->fresh()->collected_amount);
        $this->assertSame(0, FinancialTransaction::count());
        $this->postJson('/api/v1/public/projects/'.$project->slug.'/donations', [
            'donor_name' => 'Duplicate', 'donor_phone' => '01700000306',
            'amount' => '200.00', 'payment_method' => 'bkash', 'transaction_no' => 'DON-1',
            'visibility' => 'public',
        ])->assertUnprocessable()->assertJsonValidationErrors('transaction_no');

        $treasurer = User::factory()->create();
        $treasurer->assignRole('Treasurer');
        $member = User::factory()->create();
        $member->assignRole('Member');
        $this->actingAs($member)->get("/api/v1/donations/{$donationId}/proof")->assertForbidden();
        $this->postJson("/api/v1/donations/{$donationId}/verify")->assertForbidden();
        $this->actingAs($treasurer)->postJson("/api/v1/donations/{$donationId}/verify")
            ->assertOk()->assertJsonPath('receipt_no', 'NS12-DON-'.today()->year.'-0001');
        $this->get("/api/v1/donations/{$donationId}/proof")->assertOk();
        $this->assertSame('200.00', $project->fresh()->collected_amount);
        $this->assertDatabaseHas('financial_transactions', [
            'transaction_type' => 'income', 'reference_type' => 'donation',
            'reference_id' => $donationId, 'project_id' => $project->id, 'amount' => '200.00',
        ]);
        $this->postJson("/api/v1/donations/{$donationId}/verify")->assertUnprocessable();
        $this->assertSame(1, FinancialTransaction::count());

        $this->postJson("/api/v1/projects/{$project->id}/expenses", [
            'category' => 'Medical', 'amount' => '200.01', 'description' => 'Hospital bill',
            'payment_method' => 'bank',
        ])->assertUnprocessable();
        $expenseId = $this->postJson("/api/v1/projects/{$project->id}/expenses", [
            'category' => 'Medical', 'amount' => '125.00', 'description' => 'Hospital bill',
            'payment_method' => 'bank',
        ])->assertCreated()->json('id');
        $this->assertSame('125.00', $project->fresh()->expense_amount);
        $this->assertDatabaseHas('financial_transactions', [
            'transaction_type' => 'expense', 'reference_type' => 'project_expense',
            'reference_id' => $expenseId, 'project_id' => $project->id, 'amount' => '125.00',
        ]);
        $this->assertSame(1, ProjectExpense::count());
        $this->assertSame(2, FinancialTransaction::count());
        $this->getJson('/api/v1/public/projects/'.$project->slug)->assertJsonPath('expenses.0.description', 'Hospital bill')->assertDontSee('donor_phone');
    }

    public function test_rejection_does_not_change_funds_and_members_only_see_own_donations(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $project = $this->runningProject($admin);
        $donorUser = User::factory()->create(['phone' => '01700000302']);
        $donorUser->assignRole('Member');
        $donor = Member::create([
            'user_id' => $donorUser->id, 'full_name' => $donorUser->name,
            'phone' => $donorUser->phone, 'batch_year' => 2012, 'membership_status' => 'active',
        ]);
        $other = User::factory()->create(['phone' => '01700000303']);
        $other->assignRole('Member');
        Member::create(['user_id' => $other->id, 'full_name' => $other->name, 'phone' => $other->phone, 'batch_year' => 2012, 'membership_status' => 'active']);

        $donationId = $this->actingAs($donorUser)->postJson('/api/v1/public/projects/'.$project->slug.'/donations', [
            'donor_name' => $donor->full_name, 'donor_phone' => $donor->phone,
            'amount' => '50.00', 'payment_method' => 'cash', 'visibility' => 'members',
        ])->assertCreated()->json('id');
        $this->getJson('/api/v1/donations')->assertJsonCount(1, 'data');
        $this->actingAs($other)->getJson('/api/v1/donations')->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/donations/{$donationId}")->assertForbidden();

        $this->actingAs($admin)->postJson("/api/v1/donations/{$donationId}/reject", ['reason' => 'Reference not confirmed'])
            ->assertOk()->assertJsonPath('status', 'rejected');
        $this->assertSame('0.00', $project->fresh()->collected_amount);
        $this->assertSame(0, FinancialTransaction::count());
        $this->assertNull(Donation::findOrFail($donationId)->receipt_no);
    }

    public function test_help_request_review_requires_permission_and_records_approval_without_payment(): void
    {
        $id = $this->postJson('/api/v1/public/help-requests', [
            'requester_name' => 'Someone', 'requester_phone' => '01700000304',
            'help_type' => 'Medical', 'subject' => 'Treatment',
            'description' => 'Need treatment support.', 'requested_amount' => '300.00',
        ])->assertCreated()->assertJsonPath('approval_status', 'pending')->json('id');
        $member = User::factory()->create();
        $member->assignRole('Member');
        $this->actingAs($member)->getJson('/api/v1/help-requests')->assertForbidden();
        $this->patchJson("/api/v1/help-requests/{$id}", ['status' => 'approved', 'approved_amount' => '100.00'])->assertForbidden();

        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $this->actingAs($admin)->patchJson("/api/v1/help-requests/{$id}", [
            'status' => 'approved', 'approved_amount' => '301.00',
        ])->assertUnprocessable();
        $this->patchJson("/api/v1/help-requests/{$id}", [
            'status' => 'approved', 'approved_amount' => '200.00', 'review_notes' => 'Verified need',
        ])->assertOk()->assertJsonPath('approval_status', 'approved');
        $this->assertSame(0, FinancialTransaction::count());
        $this->patchJson("/api/v1/help-requests/{$id}", ['status' => 'rejected'])->assertStatus(409);
    }
}
