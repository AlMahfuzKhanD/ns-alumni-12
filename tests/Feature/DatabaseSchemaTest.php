<?php

namespace Tests\Feature;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_business_tables_and_financial_constraints_exist(): void
    {
        foreach ([
            'members', 'member_documents', 'committees', 'committee_members',
            'monthly_chada_settings', 'monthly_chadas', 'chada_payments',
            'charity_projects', 'project_images', 'project_documents',
            'donations', 'help_requests', 'account_categories',
            'financial_transactions', 'notices', 'media_files', 'activity_logs',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table: {$table}");
        }

        $this->assertTrue(Schema::hasColumns('financial_transactions', [
            'reference_type', 'reference_id', 'amount', 'transaction_date', 'deleted_at',
        ]));

        $userId = DB::table('users')->insertGetId([
            'name' => 'Test Member', 'email' => 'member@example.test',
            'password' => 'unused', 'status' => true,
        ]);
        $memberId = DB::table('members')->insertGetId([
            'user_id' => $userId, 'member_code' => 'NS12-0001',
            'full_name' => 'Test Member', 'phone' => '01700000001',
            'batch_year' => 2012,
        ]);
        DB::table('monthly_chadas')->insert([
            'member_id' => $memberId, 'year' => 2026, 'month' => 12,
            'payable_amount' => 100, 'due_amount' => 100,
        ]);

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('monthly_chadas')->insert([
            'member_id' => $memberId, 'year' => 2026, 'month' => 12,
            'payable_amount' => 100, 'due_amount' => 100,
        ]);
    }
}
