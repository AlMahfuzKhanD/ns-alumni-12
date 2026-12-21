<?php

namespace Tests\Feature;

use App\Models\ChadaPayment;
use App\Models\FinancialTransaction;
use App\Models\Member;
use App\Models\MonthlyChada;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChadaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function member(string $phone, string $status = 'active'): Member
    {
        $user = User::factory()->create(['phone' => $phone, 'status' => $status === 'active']);
        $user->assignRole('Member');

        return Member::create([
            'user_id' => $user->id, 'full_name' => $user->name, 'phone' => $phone,
            'batch_year' => 2012, 'membership_status' => $status,
            'joined_at' => today()->subMonth(),
        ]);
    }

    public function test_generation_requires_setting_and_is_repeatable_for_active_members(): void
    {
        $treasurer = User::factory()->create();
        $treasurer->assignRole('Treasurer');
        $active = $this->member('01700000201');
        $this->member('01700000202', 'inactive');
        $this->actingAs($treasurer)->postJson('/api/v1/chadas/generate', [
            'year' => today()->year, 'month' => today()->month,
        ])->assertUnprocessable();

        $this->putJson('/api/v1/chada-settings', [
            'year' => today()->year, 'monthly_amount' => '100.00',
        ])->assertOk();
        $this->postJson('/api/v1/chadas/generate', [
            'year' => today()->year, 'month' => today()->month,
        ])->assertOk()->assertJsonPath('created', 1);
        $this->postJson('/api/v1/chadas/generate', [
            'year' => today()->year, 'month' => today()->month,
        ])->assertOk()->assertJsonPath('created', 0);

        $this->assertSame(1, MonthlyChada::count());
        $this->assertSame($active->id, MonthlyChada::first()->member_id);
        $this->assertSame('100.00', MonthlyChada::first()->due_amount);
        $this->artisan('chada:generate', ['year' => today()->year, 'month' => today()->month])->assertExitCode(0);
    }

    public function test_partial_and_final_payments_create_one_ledger_entry_each_and_unique_receipts(): void
    {
        $treasurer = User::factory()->create();
        $treasurer->assignRole('Treasurer');
        $member = $this->member('01700000203');
        $due = MonthlyChada::create([
            'member_id' => $member->id, 'year' => today()->year, 'month' => today()->month,
            'payable_amount' => '100.00', 'paid_amount' => '0.00', 'due_amount' => '100.00',
            'payment_status' => 'pending',
        ]);

        $firstId = $this->actingAs($treasurer)->postJson('/api/v1/chada-payments', [
            'monthly_chada_id' => $due->id, 'amount' => '40.00', 'payment_method' => 'bkash',
            'transaction_no' => 'BK-123',
        ])->assertCreated()->assertJsonPath('receipt_no', 'NS12-CHADA-'.today()->year.'-0001')->json('id');
        $this->assertSame('partial', $due->fresh()->payment_status);
        $this->assertSame('60.00', $due->fresh()->due_amount);
        $this->assertDatabaseHas('financial_transactions', [
            'transaction_type' => 'income', 'reference_type' => 'chada_payment',
            'reference_id' => $firstId, 'amount' => '40.00', 'member_id' => $member->id,
        ]);

        $this->postJson('/api/v1/chada-payments', [
            'monthly_chada_id' => $due->id, 'amount' => '60.01', 'payment_method' => 'cash',
        ])->assertUnprocessable();
        $this->assertSame(1, ChadaPayment::count());

        $this->postJson('/api/v1/chada-payments', [
            'monthly_chada_id' => $due->id, 'amount' => '60.00', 'payment_method' => 'cash',
        ])->assertCreated()->assertJsonPath('receipt_no', 'NS12-CHADA-'.today()->year.'-0002');
        $this->assertSame('paid', $due->fresh()->payment_status);
        $this->assertSame('0.00', $due->fresh()->due_amount);
        $this->assertSame(2, FinancialTransaction::count());
        $this->postJson('/api/v1/chada-payments', [
            'monthly_chada_id' => $due->id, 'amount' => '1.00', 'payment_method' => 'cash',
        ])->assertUnprocessable();
    }

    public function test_member_sees_only_own_dues_receipts_and_private_proof(): void
    {
        Storage::fake('local');
        $treasurer = User::factory()->create();
        $treasurer->assignRole('Treasurer');
        $first = $this->member('01700000204');
        $second = $this->member('01700000205');
        $dues = collect([$first, $second])->map(fn (Member $member) => MonthlyChada::create([
            'member_id' => $member->id, 'year' => today()->year, 'month' => today()->month,
            'payable_amount' => '100.00', 'paid_amount' => '0.00', 'due_amount' => '100.00',
            'payment_status' => 'pending',
        ]));
        $paymentId = $this->actingAs($treasurer)->post('/api/v1/chada-payments', [
            'monthly_chada_id' => $dues[0]->id, 'amount' => '25.00',
            'payment_method' => 'bank', 'payment_screenshot' => UploadedFile::fake()->image('proof.png'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('id');

        $this->actingAs($second->user)->getJson('/api/v1/chadas')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.member_id', $second->id);
        $this->getJson('/api/v1/chada-payments')->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/chada-payments/{$paymentId}")->assertForbidden();
        $this->get("/api/v1/chada-payments/{$paymentId}/proof")->assertForbidden();
        $this->postJson('/api/v1/chada-payments', [
            'monthly_chada_id' => $dues[1]->id, 'amount' => '100.00', 'payment_method' => 'cash',
        ])->assertForbidden();

        $this->actingAs($first->user)->getJson('/api/v1/chada-payments')->assertJsonCount(1, 'data');
        $this->get("/api/v1/chada-payments/{$paymentId}/proof")->assertOk();

        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $this->actingAs($admin)->getJson('/api/v1/chadas')->assertJsonCount(2, 'data');
        $this->getJson("/api/v1/chada-payments/{$paymentId}")->assertOk();
        $this->postJson('/api/v1/chada-payments', [
            'monthly_chada_id' => $dues[1]->id, 'amount' => '100.00', 'payment_method' => 'cash',
        ])->assertForbidden();
    }
}
