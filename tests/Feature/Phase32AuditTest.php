<?php

namespace Tests\Feature;

use App\Models\AccountCategory;
use App\Models\ChadaPayment;
use App\Models\CharityProject;
use App\Models\Committee;
use App\Models\CommitteeMember;
use App\Models\Donation;
use App\Models\FinancialTransaction;
use App\Models\Member;
use App\Models\MonthlyChada;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase32AuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function role(string $name, string $phone): User
    {
        $user = User::factory()->create(['phone' => $phone]);
        $user->assignRole('Member');
        if (! in_array($name, ['Member', 'Committee Member', 'Treasurer', 'Advisor'], true)) {
            $user->assignRole($name);
        }
        $member = Member::create(['user_id' => $user->id, 'full_name' => $user->name, 'phone' => $phone, 'batch_year' => 2012, 'membership_status' => 'active']);

        if (in_array($name, ['Committee Member', 'Treasurer', 'Advisor'], true)) {
            $committee = Committee::create(['committee_name' => $name.' Term', 'committee_type' => $name === 'Advisor' ? 'advisor' : 'executive', 'start_date' => today(), 'status' => true]);
            CommitteeMember::create(['committee_id' => $committee->id, 'member_id' => $member->id, 'designation' => $name === 'Treasurer' ? 'Treasurer' : 'Member', 'is_active' => true]);
        }

        return $user;
    }

    public function test_role_matrix_restricts_dashboards_ledger_collection_review_and_notices(): void
    {
        $roles = [
            'Member' => [200, 403, 403, 403, 403, 200],
            'Committee Member' => [200, 403, 403, 403, 403, 200],
            'Advisor' => [200, 403, 403, 403, 403, 200],
            'Treasurer' => [200, 403, 200, 200, 403, 200],
            'Admin' => [200, 200, 403, 200, 200, 200],
            'Super Admin' => [200, 200, 200, 200, 200, 200],
        ];
        $paths = [
            '/api/v1/dashboard/member', '/api/v1/dashboard/admin', '/api/v1/dashboard/treasurer',
            '/api/v1/transactions', '/api/v1/contact-messages', '/api/v1/notices',
        ];
        foreach ($roles as $role => $expected) {
            $user = $this->role($role, '0170000090'.array_search($role, array_keys($roles)));
            $this->actingAs($user);
            foreach ($paths as $index => $path) {
                $this->getJson($path)->assertStatus($expected[$index]);
            }
            $this->postJson('/api/v1/chada-payments', [])->assertStatus(in_array($role, ['Treasurer', 'Super Admin']) ? 422 : 403);
            $this->postJson('/api/v1/notices', [])->assertStatus(in_array($role, ['Committee Member', 'Treasurer', 'Admin', 'Super Admin']) ? 422 : 403);
        }
    }

    public function test_small_partial_payments_reconcile_to_due_and_posted_ledger(): void
    {
        $treasurer = User::factory()->create();
        $treasurer->assignRole('Treasurer');
        $member = $this->role('Member', '01700000920')->member;
        $due = MonthlyChada::create([
            'member_id' => $member->id, 'year' => now()->year, 'month' => now()->month,
            'payable_amount' => '0.03', 'paid_amount' => '0.00', 'due_amount' => '0.03', 'payment_status' => 'pending',
        ]);
        $this->actingAs($treasurer);
        for ($part = 1; $part <= 3; $part++) {
            $this->postJson('/api/v1/chada-payments', [
                'monthly_chada_id' => $due->id, 'amount' => '0.01', 'payment_method' => 'cash',
            ])->assertCreated();
            $this->assertSame(number_format($part / 100, 2, '.', ''), $due->fresh()->paid_amount);
            $this->assertSame(number_format((3 - $part) / 100, 2, '.', ''), $due->fresh()->due_amount);
        }
        $this->postJson('/api/v1/chada-payments', [
            'monthly_chada_id' => $due->id, 'amount' => '0.01', 'payment_method' => 'cash',
        ])->assertUnprocessable();
        $this->assertSame('paid', $due->fresh()->payment_status);
        $this->assertSame(3, ChadaPayment::where('monthly_chada_id', $due->id)->count());
        $this->getJson('/api/v1/dashboard/treasurer')->assertJsonPath('balance', 0.03)->assertJsonPath('outstanding_chada', 0);
        $this->getJson('/api/v1/financial-reports')->assertJsonPath('totals.balance', 0.03);
    }

    public function test_refunds_keep_public_member_and_treasurer_totals_in_sync(): void
    {
        $admin = $this->role('Admin', '01700000911');
        $treasurer = $this->role('Treasurer', '01700000912');
        $member = $this->role('Member', '01700000913');
        $memberId = $member->member->id;
        $due = MonthlyChada::create([
            'member_id' => $memberId, 'year' => now()->year, 'month' => now()->month,
            'payable_amount' => '100.00', 'paid_amount' => '100.00', 'due_amount' => '0.00', 'payment_status' => 'paid',
        ]);
        $payment = ChadaPayment::create(['monthly_chada_id' => $due->id, 'member_id' => $memberId, 'payment_method' => 'cash', 'amount' => '100.00', 'payment_date' => now(), 'collected_by' => $treasurer->id]);
        $category = AccountCategory::create(['category_name' => 'Monthly Chada', 'category_type' => 'income', 'status' => true]);
        $chadaEntry = FinancialTransaction::create(['transaction_type' => 'income', 'category_id' => $category->id, 'member_id' => $memberId, 'reference_type' => 'chada_payment', 'reference_id' => $payment->id, 'amount' => '100.00', 'transaction_date' => now(), 'payment_method' => 'cash', 'created_by' => $treasurer->id]);
        $project = CharityProject::create([
            'project_code' => 'QA-1', 'title' => 'QA Fund', 'slug' => 'qa-fund', 'project_type' => 'Aid',
            'beneficiary_name' => 'Person', 'beneficiary_type' => 'member', 'target_amount' => '500.00',
            'collected_amount' => '50.00', 'expense_amount' => '0.00', 'short_description' => 'Aid',
            'full_description' => 'Aid', 'start_date' => today(), 'visibility' => 'public',
            'project_status' => 'running', 'created_by' => $admin->id,
        ]);
        $donation = Donation::create(['project_id' => $project->id, 'donor_member_id' => $memberId, 'donor_name' => $member->name, 'donor_phone' => $member->phone, 'payment_method' => 'cash', 'amount' => '50.00', 'donation_date' => now(), 'status' => 'verified', 'visibility' => 'public']);
        $donationCategory = AccountCategory::create(['category_name' => 'Project Donation', 'category_type' => 'income', 'status' => true]);
        $donationEntry = FinancialTransaction::create(['transaction_type' => 'income', 'category_id' => $donationCategory->id, 'member_id' => $memberId, 'project_id' => $project->id, 'reference_type' => 'donation', 'reference_id' => $donation->id, 'amount' => '50.00', 'transaction_date' => now(), 'payment_method' => 'cash', 'created_by' => $treasurer->id]);

        $this->actingAs($member)->getJson('/api/v1/dashboard/member')->assertJsonPath('paid_total', 100)->assertJsonPath('verified_donation_total', 50);
        $this->getJson('/api/v1/public/overview')->assertJsonPath('verified_donations', 50);
        $chadaRefund = $this->actingAs($treasurer)->postJson("/api/v1/transactions/{$chadaEntry->id}/corrections", ['kind' => 'refund', 'amount' => '30.00', 'reason' => 'Returned cash'])->assertCreated()->json('id');
        $donationRefund = $this->postJson("/api/v1/transactions/{$donationEntry->id}/corrections", ['kind' => 'refund', 'amount' => '20.00', 'reason' => 'Returned gift'])->assertCreated()->json('id');
        $this->getJson('/api/v1/dashboard/treasurer')->assertJsonPath('balance', 150);
        $this->actingAs($admin)->patchJson("/api/v1/transactions/{$chadaRefund}/review", ['decision' => 'approve'])->assertOk();
        $this->patchJson("/api/v1/transactions/{$donationRefund}/review", ['decision' => 'approve'])->assertOk();
        $this->getJson('/api/v1/dashboard/admin')->assertJsonPath('month_chada_paid', 70);
        $this->actingAs($treasurer)->getJson('/api/v1/dashboard/treasurer')->assertJsonPath('balance', 100)->assertJsonPath('outstanding_chada', 30);
        $this->actingAs($member)->getJson('/api/v1/dashboard/member')->assertJsonPath('paid_total', 70)->assertJsonPath('due_total', 30)->assertJsonPath('verified_donation_total', 30);
        $this->getJson('/api/v1/public/overview')->assertJsonPath('verified_donations', 30);
        $this->actingAs($admin)->getJson('/api/v1/financial-reports')->assertJsonPath('totals.balance', 100);
    }
}
