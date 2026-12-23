<?php

namespace Tests\Feature;

use App\Models\AccountCategory;
use App\Models\ChadaPayment;
use App\Models\CharityProject;
use App\Models\FinancialTransaction;
use App\Models\Member;
use App\Models\MonthlyChada;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_manual_entries_feed_ledger_reports_and_export_with_private_proof(): void
    {
        Storage::fake('local');
        $treasurer = User::factory()->create();
        $treasurer->assignRole('Treasurer');
        $incomeCategory = $this->actingAs($treasurer)->postJson('/api/v1/account-categories', [
            'category_name' => 'Sponsorship', 'category_type' => 'income',
        ])->assertCreated()->json('id');
        $expenseCategory = $this->postJson('/api/v1/account-categories', [
            'category_name' => 'Office', 'category_type' => 'expense',
        ])->assertCreated()->json('id');
        $incomeId = $this->postJson('/api/v1/income', [
            'category_id' => $incomeCategory, 'amount' => '200.00',
            'payment_method' => 'bank', 'description' => 'Sponsor payment',
        ])->assertCreated()->json('id');
        $this->postJson('/api/v1/expenses', [
            'category_id' => $incomeCategory, 'amount' => '10.00',
            'payment_method' => 'cash', 'description' => 'Wrong category',
        ])->assertUnprocessable();
        $expenseId = $this->post('/api/v1/expenses', [
            'category_id' => $expenseCategory, 'amount' => '50.00',
            'payment_method' => 'cash', 'description' => 'Printer paper',
            'proof' => UploadedFile::fake()->image('voucher.png'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('id');

        $this->getJson('/api/v1/transactions')->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/financial-reports')->assertJsonPath('totals.income', 200)
            ->assertJsonPath('totals.expense', 50)->assertJsonPath('totals.balance', 150)
            ->assertJsonCount(2, 'byCategory');
        $export = $this->get('/api/v1/financial-reports/export')->assertOk();
        $this->assertStringContainsString('Sponsor payment', $export->streamedContent());
        $this->get("/api/v1/transactions/{$expenseId}/proof")->assertOk();
        $this->assertSame(2, FinancialTransaction::count());

        $member = User::factory()->create();
        $member->assignRole('Member');
        $this->actingAs($member)->getJson('/api/v1/transactions')->assertForbidden();
        $this->getJson('/api/v1/financial-reports')->assertForbidden();
        $this->get("/api/v1/transactions/{$expenseId}/proof")->assertForbidden();
        $this->assertSame('posted', FinancialTransaction::findOrFail($incomeId)->status);
    }

    public function test_correction_requires_admin_review_and_keeps_original_history(): void
    {
        $treasurer = User::factory()->create();
        $treasurer->assignRole('Treasurer');
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $category = AccountCategory::create(['category_name' => 'General income', 'category_type' => 'income', 'status' => true]);
        $original = $this->actingAs($treasurer)->postJson('/api/v1/income', [
            'category_id' => $category->id, 'amount' => '100.00',
            'payment_method' => 'cash', 'description' => 'Original income',
        ])->assertCreated()->json('id');

        $correction = $this->postJson("/api/v1/transactions/{$original}/corrections", [
            'kind' => 'adjustment', 'amount' => '40.00', 'reason' => 'Duplicate amount',
        ])->assertCreated()->assertJsonPath('status', 'pending')->assertJsonPath('direction', 'debit')->json('id');
        $this->getJson('/api/v1/financial-reports')->assertJsonPath('totals.balance', 100);
        $this->patchJson("/api/v1/transactions/{$correction}/review", ['decision' => 'approve'])->assertForbidden();
        $this->postJson("/api/v1/transactions/{$original}/corrections", [
            'kind' => 'refund', 'amount' => '61.00', 'reason' => 'Too much',
        ])->assertUnprocessable();

        $this->actingAs($admin)->patchJson("/api/v1/transactions/{$correction}/review", ['decision' => 'approve'])
            ->assertOk()->assertJsonPath('status', 'posted');
        $this->getJson('/api/v1/financial-reports')->assertJsonPath('totals.corrections', -40)
            ->assertJsonPath('totals.balance', 60);
        $this->assertSame('100.00', FinancialTransaction::findOrFail($original)->amount);
        $this->patchJson("/api/v1/transactions/{$correction}/review", ['decision' => 'approve'])->assertUnprocessable();
        $this->getJson("/api/v1/transactions/{$original}")->assertJsonCount(1, 'corrections');
        $this->getJson('/api/v1/accounting/audit')->assertOk()->assertJsonPath('data.0.action', 'correction_approve');
    }

    public function test_refund_reopens_chada_due_only_after_approval(): void
    {
        $treasurer = User::factory()->create();
        $treasurer->assignRole('Treasurer');
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $memberUser = User::factory()->create(['phone' => '01700000401']);
        $memberUser->assignRole('Member');
        $member = Member::create(['user_id' => $memberUser->id, 'full_name' => 'Alumnus', 'phone' => $memberUser->phone, 'batch_year' => 2012, 'membership_status' => 'active']);
        $due = MonthlyChada::create(['member_id' => $member->id, 'year' => today()->year, 'month' => today()->month, 'payable_amount' => '100.00', 'paid_amount' => '100.00', 'due_amount' => '0.00', 'payment_status' => 'paid']);
        $payment = ChadaPayment::create(['monthly_chada_id' => $due->id, 'member_id' => $member->id, 'payment_method' => 'cash', 'amount' => '100.00', 'payment_date' => now(), 'collected_by' => $treasurer->id]);
        $category = AccountCategory::create(['category_name' => 'Monthly Chada', 'category_type' => 'income', 'status' => true]);
        $original = FinancialTransaction::create(['transaction_type' => 'income', 'category_id' => $category->id, 'member_id' => $member->id, 'reference_type' => 'chada_payment', 'reference_id' => $payment->id, 'amount' => '100.00', 'transaction_date' => now(), 'payment_method' => 'cash', 'created_by' => $treasurer->id]);

        $correction = $this->actingAs($treasurer)->postJson("/api/v1/transactions/{$original->id}/corrections", [
            'kind' => 'refund', 'amount' => '30.00', 'reason' => 'Returned excess cash',
        ])->assertCreated()->json('id');
        $this->assertSame('paid', $due->fresh()->payment_status);
        $this->actingAs($admin)->patchJson("/api/v1/transactions/{$correction}/review", ['decision' => 'approve'])->assertOk();
        $this->assertSame('partial', $due->fresh()->payment_status);
        $this->assertSame('70.00', $due->fresh()->paid_amount);
        $this->assertSame('30.00', $due->fresh()->due_amount);
        $this->getJson('/api/v1/financial-reports')->assertJsonPath('totals.balance', 70);
    }

    public function test_project_correction_updates_summary_and_rejected_request_has_no_effect(): void
    {
        $treasurer = User::factory()->create();
        $treasurer->assignRole('Treasurer');
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $project = CharityProject::create([
            'project_code' => 'NS12-PRJ-0099', 'title' => 'Support', 'slug' => 'support',
            'project_type' => 'Aid', 'beneficiary_name' => 'Person', 'beneficiary_type' => 'member',
            'target_amount' => '300.00', 'collected_amount' => '200.00', 'expense_amount' => '0.00',
            'short_description' => 'Support', 'full_description' => 'Support fund',
            'start_date' => today(), 'visibility' => 'public', 'project_status' => 'completed',
            'created_by' => $admin->id,
        ]);
        $category = AccountCategory::create(['category_name' => 'Project Donation', 'category_type' => 'income', 'status' => true]);
        $original = FinancialTransaction::create([
            'transaction_type' => 'income', 'category_id' => $category->id, 'project_id' => $project->id,
            'reference_type' => 'donation', 'reference_id' => 99, 'amount' => '200.00',
            'transaction_date' => now(), 'payment_method' => 'bkash', 'created_by' => $treasurer->id,
        ]);
        $first = $this->actingAs($treasurer)->postJson("/api/v1/transactions/{$original->id}/corrections", [
            'kind' => 'refund', 'amount' => '50.00', 'reason' => 'Partial return',
        ])->assertCreated()->json('id');
        $this->actingAs($admin)->patchJson("/api/v1/transactions/{$first}/review", ['decision' => 'reject'])
            ->assertOk()->assertJsonPath('status', 'rejected');
        $this->assertSame('200.00', $project->fresh()->collected_amount);
        $this->getJson('/api/v1/financial-reports')->assertJsonPath('totals.balance', 200);

        $second = $this->actingAs($treasurer)->postJson("/api/v1/transactions/{$original->id}/corrections", [
            'kind' => 'refund', 'amount' => '50.00', 'reason' => 'Partial return confirmed',
        ])->assertCreated()->json('id');
        $this->actingAs($admin)->patchJson("/api/v1/transactions/{$second}/review", ['decision' => 'approve'])->assertOk();
        $this->assertSame('150.00', $project->fresh()->collected_amount);
        $this->getJson('/api/v1/financial-reports')->assertJsonPath('totals.balance', 150)
            ->assertJsonPath('byProject.0.balance', 150);
        $this->getJson('/api/v1/public/projects/support')->assertJsonPath('ledger_corrections.0.amount', '50.00')
            ->assertDontSee('Partial return confirmed');

        $project->update(['expense_amount' => '140.00']);
        $third = $this->actingAs($treasurer)->postJson("/api/v1/transactions/{$original->id}/corrections", [
            'kind' => 'refund', 'amount' => '20.00', 'reason' => 'Requested after spending',
        ])->assertCreated()->json('id');
        $this->actingAs($admin)->patchJson("/api/v1/transactions/{$third}/review", ['decision' => 'approve'])->assertUnprocessable();
        $this->assertSame('pending', FinancialTransaction::findOrFail($third)->status);
        $this->assertSame('150.00', $project->fresh()->collected_amount);
    }
}
