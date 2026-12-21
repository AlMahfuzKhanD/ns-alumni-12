<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\User;
use App\Support\SyncCommitteeRoles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $request->merge([
            'phone' => trim((string) $request->input('phone')),
            'email' => $request->filled('email') ? strtolower(trim((string) $request->input('email'))) : null,
        ]);

        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'regex:/^01[0-9]{9}$/', 'unique:users,phone', 'unique:members,phone'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)->mixedCase()->numbers()->symbols()],
            'batch_year' => ['required', 'integer', 'between:1900,'.now()->year],
            'address' => ['required', 'string', 'max:2000'],
            'blood_group' => ['nullable', 'string', 'max:5'],
            'profession' => ['nullable', 'string', 'max:255'],
            'organization' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($data): void {
            $user = User::create([
                'name' => $data['full_name'],
                'phone' => $data['phone'],
                'email' => $data['email'] ?? null,
                'password' => $data['password'],
                'status' => false,
            ]);

            Member::create([
                'user_id' => $user->id,
                'full_name' => $data['full_name'],
                'phone' => $data['phone'],
                'email' => $data['email'] ?? null,
                'batch_year' => $data['batch_year'],
                'address' => $data['address'],
                'blood_group' => $data['blood_group'] ?? null,
                'profession' => $data['profession'] ?? null,
                'organization' => $data['organization'] ?? null,
                'membership_status' => 'pending',
            ]);

            $user->assignRole('Member');
        });

        return response()->json(['message' => 'Application received. An administrator must approve your membership before you can sign in.'], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $request->merge(['identifier' => trim((string) $request->input('identifier'))]);

        $data = $request->validate([
            'identifier' => ['required', 'string'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        $field = filter_var($data['identifier'], FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';

        if (! Auth::guard('web')->attempt([
            $field => $data['identifier'],
            'password' => $data['password'],
            'status' => true,
        ], $data['remember'] ?? false)) {
            return response()->json(['message' => 'The supplied credentials are invalid or the account is not active.'], 422);
        }

        $user = Auth::user();
        if ($user->member && $user->member->membership_status !== 'active') {
            Auth::logout();

            return response()->json(['message' => 'The supplied credentials are invalid or the account is not active.'], 422);
        }

        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        SyncCommitteeRoles::forUser($user);

        return response()->json($this->profilePayload($user));
    }

    public function profile(Request $request): JsonResponse
    {
        return response()->json($this->profilePayload($request->user()));
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        Auth::guard('sanctum')->forgetUser();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Signed out.']);
    }

    private function profilePayload(User $user): array
    {
        return [
            'user' => array_merge($user->only(['id', 'name', 'email', 'phone', 'last_login_at']), [
                'member' => $user->member?->only(['member_code', 'batch_year', 'profession', 'blood_group', 'membership_status']),
            ]),
            'roles' => $user->getRoleNames()->values(),
            'permissions' => $user->getAllPermissions()->pluck('name')->values(),
        ];
    }
}
