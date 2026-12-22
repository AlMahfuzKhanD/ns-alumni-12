<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MediaFile;
use App\Models\Notice;
use App\Support\RecordActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class NoticeController extends Controller
{
    public function publicIndex(Request $request): JsonResponse
    {
        return $this->listing($request, true);
    }

    public function index(Request $request): JsonResponse
    {
        return $this->listing($request, false);
    }

    private function listing(Request $request, bool $public): JsonResponse
    {
        $filters = $request->validate([
            'type' => ['nullable', Rule::in(['notice', 'event', 'job', 'announcement', 'not_job'])],
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['draft', 'published', 'archived'])],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);
        $query = Notice::query();
        if ($public) {
            $query->where('visibility', 'public')->where('status', 'published')->where('published_at', '<=', now())
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
        } elseif (! $request->user()->can('publish-notices')) {
            $allowed = $request->user()->hasRole('Committee Member') ? ['public', 'members', 'committee'] : ['public', 'members'];
            $query->where(fn ($q) => $q->where(fn ($q) => $q->whereIn('visibility', $allowed)->where('status', 'published')->where('published_at', '<=', now())
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now())))
                ->orWhere(fn ($q) => $q->where('created_by', $request->user()->id)->where('status', 'draft')));
        }
        $page = $query->when($filters['type'] ?? null, fn ($q, $v) => $v === 'not_job' ? $q->where('notice_type', '!=', 'job') : $q->where('notice_type', $v))
            ->when($filters['search'] ?? null, fn ($q, $v) => $q->where('title', 'like', "%{$v}%"))
            ->when(! $public && ($filters['status'] ?? null), fn ($q) => $q->where('status', $filters['status']))
            ->orderByDesc('id')->paginate($filters['per_page'] ?? 12);
        $page->getCollection()->transform(fn ($notice) => $this->present($notice));

        return response()->json($page);
    }

    public function publicShow(string $slug): JsonResponse
    {
        $notice = Notice::where('slug', $slug)->firstOrFail();
        abort_unless($notice->visibility === 'public' && $notice->isLive(), 404);

        return response()->json($this->present($notice));
    }

    public function show(Request $request, Notice $notice): JsonResponse
    {
        $this->authorizeView($request, $notice);

        return response()->json($this->present($notice));
    }

    private function authorizeView(Request $request, Notice $notice): void
    {
        if ($request->user()->can('publish-notices') || ($notice->status === 'draft' && $notice->created_by === $request->user()->id)) {
            return;
        }
        $allowed = $request->user()->hasRole('Committee Member') ? ['public', 'members', 'committee'] : ['public', 'members'];
        abort_unless($notice->isLive() && in_array($notice->visibility, $allowed, true), 403);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateNotice($request);
        $notice = Notice::create([...$data, 'slug' => Str::slug($data['title']).'-'.Str::lower(Str::random(8)), 'created_by' => $request->user()->id, 'status' => 'draft']);
        RecordActivity::add($request, 'notices', 'created', null, ['notice_id' => $notice->id]);

        return response()->json($this->present($notice), 201);
    }

    public function update(Request $request, Notice $notice): JsonResponse
    {
        abort_unless($notice->status === 'draft' || $request->user()->can('edit-notices') && $notice->status === 'published', 409);
        abort_unless($request->user()->can('edit-notices') || $notice->created_by === $request->user()->id && $request->user()->can('create-notices'), 403);
        $data = $this->validateNotice($request, $notice);
        $before = $notice->only(array_keys($data));
        $notice->update($data);
        RecordActivity::add($request, 'notices', 'updated', $before, ['notice_id' => $notice->id, ...$data]);

        return response()->json($this->present($notice->fresh()));
    }

    public function publish(Request $request, Notice $notice): JsonResponse
    {
        abort_unless($notice->status === 'draft', 409);
        $data = $request->validate(['published_at' => ['nullable', 'date'], 'expires_at' => ['nullable', 'date']]);
        $publish = $data['published_at'] ?? now();
        $expire = $data['expires_at'] ?? $notice->expires_at;
        if ($expire && Carbon::parse($expire)->lte(Carbon::parse($publish))) {
            throw ValidationException::withMessages(['expires_at' => 'Expiration must be after publishing.']);
        }
        $notice->update(['status' => 'published', 'published_at' => $publish, 'expires_at' => $expire]);
        RecordActivity::add($request, 'notices', 'published', null, ['notice_id' => $notice->id, 'published_at' => $notice->published_at]);

        return response()->json($this->present($notice->fresh()));
    }

    public function archive(Request $request, Notice $notice): JsonResponse
    {
        abort_unless($notice->status !== 'archived', 409);
        $notice->update(['status' => 'archived']);
        RecordActivity::add($request, 'notices', 'archived', null, ['notice_id' => $notice->id]);

        return response()->json($this->present($notice->fresh()));
    }

    private function validateNotice(Request $request, ?Notice $notice = null): array
    {
        $required = $notice ? 'sometimes' : 'required';
        $data = $request->validate([
            'notice_type' => [$required, Rule::in(['notice', 'event', 'job', 'announcement'])],
            'title' => [$required, 'string', 'max:255'],
            'short_description' => ['nullable', 'string', 'max:1000'],
            'description' => [$required, 'string', 'max:20000'],
            'visibility' => ['sometimes', Rule::in(['public', 'members', 'committee'])],
            'expires_at' => ['nullable', 'date'],
            'is_urgent' => ['sometimes', 'boolean'],
            'details' => ['nullable', 'array:company,job_type,workplace,deadline,location,salary,experience,apply_url,contact,event_at,venue,organizer'],
            'details.company' => ['nullable', 'string', 'max:255'],
            'details.job_type' => ['nullable', 'string', 'max:100'],
            'details.workplace' => ['nullable', 'string', 'max:100'],
            'details.deadline' => ['nullable', 'date'],
            'details.location' => ['nullable', 'string', 'max:255'],
            'details.salary' => ['nullable', 'string', 'max:100'],
            'details.experience' => ['nullable', 'string', 'max:1000'],
            'details.apply_url' => ['nullable', 'url:http,https', 'max:2048'],
            'details.contact' => ['nullable', 'string', 'max:255'],
            'details.event_at' => ['nullable', 'date'],
            'details.venue' => ['nullable', 'string', 'max:255'],
            'details.organizer' => ['nullable', 'string', 'max:255'],
        ]);
        $type = $data['notice_type'] ?? $notice?->notice_type;
        $details = $data['details'] ?? $notice?->details ?? [];
        if ($type === 'job' && empty($details['company'])) {
            throw ValidationException::withMessages(['details.company' => 'Company is required for a job circular.']);
        }
        if ($type === 'event' && empty($details['event_at'])) {
            throw ValidationException::withMessages(['details.event_at' => 'Event date is required.']);
        }
        if ($notice && $notice->status === 'published' && isset($data['expires_at']) && Carbon::parse($data['expires_at'])->lte($notice->published_at)) {
            throw ValidationException::withMessages(['expires_at' => 'Expiration must be after publishing.']);
        }

        return $data;
    }

    private function present(Notice $notice): array
    {
        $data = $notice->toArray();
        $media = $notice->featured_image ? MediaFile::find($notice->featured_image) : null;
        $data['media_url'] = $media ? ($notice->visibility === 'public' && $notice->isLive() ? '/api/v1/public/media/'.$media->id : '/api/v1/media/'.$media->id) : null;
        $data['effective_status'] = $notice->status === 'published' ? ($notice->published_at?->isFuture() ? 'scheduled' : ($notice->expires_at?->isPast() ? 'expired' : 'published')) : $notice->status;

        return $data;
    }
}
