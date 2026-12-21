<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->withHeaders(['Accept' => 'application/json', 'Referer' => 'http://localhost/']);
    }

    public function test_registration_creates_a_pending_member_and_rejects_login(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'full_name' => 'Test Alumni',
            'phone' => '01700000001',
            'password' => 'SecurePass1!',
            'password_confirmation' => 'SecurePass1!',
            'batch_year' => 2012,
            'address' => 'Dhaka',
        ])->assertCreated();

        $user = User::where('phone', '01700000001')->firstOrFail();
        $this->assertFalse($user->status);
        $this->assertNull($user->email);
        $this->assertTrue(Hash::check('SecurePass1!', $user->password));
        $this->assertTrue($user->hasRole('Member'));
        $this->assertSame('pending', $user->member->membership_status);
        $this->assertNull($user->member->member_code);

        $this->postJson('/api/v1/auth/login', [
            'identifier' => '01700000001', 'password' => 'SecurePass1!',
        ])->assertUnprocessable();
        $this->getJson('/api/v1/auth/profile')->assertUnauthorized();
    }

    public function test_active_member_can_sign_in_read_profile_and_sign_out(): void
    {
        $user = User::factory()->create(['phone' => '01700000002']);
        $user->assignRole('Member');
        Member::create([
            'user_id' => $user->id, 'full_name' => $user->name,
            'phone' => '01700000002', 'batch_year' => 2012,
            'membership_status' => 'active',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'identifier' => $user->email, 'password' => 'password',
        ])->assertOk()->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('roles.0', 'Member');

        $this->assertNotNull($user->fresh()->last_login_at);
        $this->getJson('/api/v1/auth/profile')->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('permissions.0', 'view-chada')
            ->assertDontSee('password');

        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->getJson('/api/v1/auth/profile')->assertUnauthorized();
    }

    public function test_wrong_password_and_suspended_member_are_denied(): void
    {
        $user = User::factory()->create(['phone' => '01700000003']);
        $user->assignRole('Member');
        Member::create([
            'user_id' => $user->id, 'full_name' => $user->name,
            'phone' => '01700000003', 'batch_year' => 2012,
            'membership_status' => 'suspended',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'identifier' => $user->email, 'password' => 'wrong',
        ])->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', [
            'identifier' => $user->email, 'password' => 'password',
        ])->assertUnprocessable();
        $this->getJson('/api/v1/auth/profile')->assertUnauthorized();
    }

    public function test_permissions_deny_members_and_allow_admins(): void
    {
        Route::get('/api/v1/test-admin-only', fn () => response()->noContent())
            ->middleware(['auth:sanctum', 'active', 'can:view-admin-dashboard']);

        $member = User::factory()->create();
        $member->assignRole('Member');
        $this->actingAs($member)->getJson('/api/v1/test-admin-only')->assertForbidden();

        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $this->actingAs($admin)->getJson('/api/v1/test-admin-only')->assertNoContent();

        $admin->update(['status' => false]);
        $this->getJson('/api/v1/test-admin-only')->assertForbidden();
    }

    public function test_password_reset_uses_email_link_and_strong_new_password(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
        Notification::assertSentTo($user, ResetPassword::class);

        $token = Password::createToken($user);
        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'NewSecurePass1!',
            'password_confirmation' => 'NewSecurePass1!',
        ])->assertOk();

        $this->assertTrue(Hash::check('NewSecurePass1!', $user->fresh()->password));
    }

    public function test_super_admin_seed_requires_explicit_credentials_and_is_repeatable(): void
    {
        config()->set('ns12.super_admin', [
            'name' => 'Initial Admin',
            'email' => 'admin@example.test',
            'password' => 'SuperSecurePass1!',
        ]);

        $this->seed(SuperAdminSeeder::class);
        $this->seed(SuperAdminSeeder::class);

        $this->assertSame(1, User::where('email', 'admin@example.test')->count());
        $user = User::where('email', 'admin@example.test')->firstOrFail();
        $this->assertTrue($user->status);
        $this->assertTrue($user->hasRole('Super Admin'));
    }
}
