<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\User;
use App\Support\RecordActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MemberController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['pending', 'active', 'inactive', 'suspended'])],
            'batch_year' => ['nullable', 'integer'],
            'blood_group' => ['nullable', 'string', 'max:5'],
            'profession' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $members = Member::query()
            ->select(['id', 'member_code', 'full_name', 'phone', 'blood_group', 'profession', 'organization', 'batch_year', 'membership_status', 'created_at'])
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(function ($query) use ($search) {
                $query->where('full_name', 'like', "%{$search}%")
                    ->orWhere('member_code', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            }))
            ->when($filters['status'] ?? null, fn ($query, $value) => $query->where('membership_status', $value))
            ->when($filters['batch_year'] ?? null, fn ($query, $value) => $query->where('batch_year', $value))
            ->when($filters['blood_group'] ?? null, fn ($query, $value) => $query->where('blood_group', $value))
            ->when($filters['profession'] ?? null, fn ($query, $value) => $query->where('profession', 'like', "%{$value}%"))
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 20);

        return response()->json($members);
    }

    public function pending(): JsonResponse
    {
        return response()->json(Member::query()->where('membership_status', 'pending')
            ->orderBy('created_at')->paginate(20));
    }

    public function export(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Member Code', 'Full Name', 'Phone', 'Batch Year', 'Blood Group', 'Profession', 'Organization', 'Status']);
            Member::query()->orderBy('id')->cursor()->each(function (Member $member) use ($output): void {
                $cells = [
                    $member->member_code, $member->full_name, $member->phone,
                    $member->batch_year, $member->blood_group, $member->profession,
                    $member->organization, $member->membership_status,
                ];
                fputcsv($output, array_map(fn ($value) => is_string($value) && preg_match('/^[\s]*[=+\-@]/u', $value) ? "'".$value : $value, $cells));
            });
            fclose($output);
        }, 'ns12-members.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function show(Request $request, Member $member): JsonResponse
    {
        $data = $member->load('assignments.committee')->toArray();
        if (! $request->user()->can('approve-members')) {
            unset($data['rejection_reason'], $data['reviewed_by']);
        }

        return response()->json($data);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'regex:/^01[0-9]{9}$/', 'unique:users,phone', 'unique:members,phone'],
            'email' => ['nullable', 'email', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)->mixedCase()->numbers()->symbols()],
            'batch_year' => ['required', 'integer', 'between:1900,'.now()->year],
            'address' => ['required', 'string', 'max:2000'],
            'blood_group' => ['nullable', 'string', 'max:5'],
            'profession' => ['nullable', 'string', 'max:255'],
            'organization' => ['nullable', 'string', 'max:255'],
        ]);

        $member = DB::transaction(function () use ($request, $data): Member {
            $user = User::create([
                'name' => $data['full_name'], 'phone' => $data['phone'],
                'email' => $data['email'] ?? null, 'password' => $data['password'], 'status' => true,
            ]);
            $user->assignRole('Member');

            $member = Member::create([
                ...collect($data)->except('password')->all(),
                'user_id' => $user->id,
                'membership_status' => 'active',
                'joined_at' => today(),
                'created_by' => $request->user()->id,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
            $member->update(['member_code' => self::code($member)]);
            RecordActivity::add($request, 'members', 'created', null, ['member_id' => $member->id]);

            return $member;
        });

        return response()->json($member, 201);
    }

    public function update(Request $request, Member $member): JsonResponse
    {
        $data = $request->validate([
            'full_name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => ['sometimes', 'required', 'regex:/^01[0-9]{9}$/', Rule::unique('members')->ignore($member->id), Rule::unique('users')->ignore($member->user_id)],
            'email' => ['sometimes', 'nullable', 'email', Rule::unique('users')->ignore($member->user_id)],
            'batch_year' => ['sometimes', 'required', 'integer', 'between:1900,'.now()->year],
            'address' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'blood_group' => ['sometimes', 'nullable', 'string', 'max:5'],
            'profession' => ['sometimes', 'nullable', 'string', 'max:255'],
            'organization' => ['sometimes', 'nullable', 'string', 'max:255'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        DB::transaction(function () use ($request, $member, $data): void {
            $before = $member->only(array_keys($data));
            $member->fill([...$data, 'updated_by' => $request->user()->id])->save();
            $userChanges = [];
            foreach (['full_name' => 'name', 'phone' => 'phone', 'email' => 'email'] as $memberField => $userField) {
                if (array_key_exists($memberField, $data)) {
                    $userChanges[$userField] = $data[$memberField];
                }
            }
            if ($userChanges && $member->user) {
                $member->user->update($userChanges);
            }
            RecordActivity::add($request, 'members', 'updated', $before, $data);
        });

        return response()->json($member->fresh());
    }

    public function updateMine(Request $request): JsonResponse
    {
        $member = $request->user()->member;
        abort_unless($member, 404);
        $data = $request->validate([
            'address' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'blood_group' => ['sometimes', 'nullable', 'string', 'max:5'],
            'profession' => ['sometimes', 'nullable', 'string', 'max:255'],
            'organization' => ['sometimes', 'nullable', 'string', 'max:255'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'emergency_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
        ]);

        DB::transaction(function () use ($request, $member, $data): void {
            $before = $member->only(array_keys($data));
            $member->fill($data)->save();
            RecordActivity::add($request, 'members', 'self_updated', $before, $data);
        });

        return response()->json($member->fresh());
    }

    public function approve(Request $request, Member $member): JsonResponse
    {
        $member = DB::transaction(function () use ($request, $member): Member {
            $member = Member::whereKey($member->id)->lockForUpdate()->firstOrFail();
            abort_unless($member->membership_status === 'pending' && $member->user, 409, 'Only pending accounts can be approved.');
            $member->update([
                'member_code' => $member->member_code ?? self::code($member),
                'membership_status' => 'active', 'joined_at' => today(),
                'reviewed_by' => $request->user()->id, 'reviewed_at' => now(),
                'rejection_reason' => null,
            ]);
            $member->user->update(['status' => true]);
            RecordActivity::add($request, 'members', 'approved', ['status' => 'pending'], ['member_id' => $member->id, 'member_code' => $member->member_code]);

            return $member;
        });

        return response()->json($member);
    }

    public function reject(Request $request, Member $member): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $member = DB::transaction(function () use ($request, $member, $data): Member {
            $member = Member::whereKey($member->id)->lockForUpdate()->firstOrFail();
            abort_unless($member->membership_status === 'pending', 409, 'Only pending accounts can be rejected.');
            $member->update([
                'membership_status' => 'inactive', 'rejection_reason' => $data['reason'],
                'reviewed_by' => $request->user()->id, 'reviewed_at' => now(),
            ]);
            $member->user?->update(['status' => false]);
            RecordActivity::add($request, 'members', 'rejected', ['status' => 'pending'], ['member_id' => $member->id, 'reason' => $data['reason']]);

            return $member;
        });

        return response()->json($member);
    }

    public function setStatus(Request $request, Member $member): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'inactive', 'suspended'])]]);
        abort_if($member->membership_status === 'pending', 409, 'Review a pending account first.');
        abort_if($member->rejection_reason !== null, 409, 'A rejected application cannot be activated here.');

        DB::transaction(function () use ($request, $member, $data): void {
            $old = $member->membership_status;
            $member->update(['membership_status' => $data['status'], 'updated_by' => $request->user()->id]);
            $member->user?->update(['status' => $data['status'] === 'active']);
            RecordActivity::add($request, 'members', 'status_changed', ['status' => $old], ['status' => $data['status'], 'member_id' => $member->id]);
        });

        return response()->json($member->fresh());
    }

    public function destroy(Request $request, Member $member): JsonResponse
    {
        DB::transaction(function () use ($request, $member): void {
            $member->user?->update(['status' => false]);
            $member->delete();
            RecordActivity::add($request, 'members', 'deleted', ['member_id' => $member->id]);
        });

        return response()->json(['message' => 'Member archived.']);
    }

    private static function code(Member $member): string
    {
        return 'NS12-'.str_pad((string) $member->id, 4, '0', STR_PAD_LEFT);
    }
}
