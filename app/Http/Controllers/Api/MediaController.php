<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CharityProject;
use App\Models\MediaFile;
use App\Models\Member;
use App\Models\Notice;
use App\Support\RecordActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController extends Controller
{
    public function upload(Request $request): JsonResponse
    {
        $input = $request->validate([
            'collection' => ['required', Rule::in(['notice_banner', 'notice_attachment', 'profile', 'beneficiary', 'project_gallery', 'project_document', 'member_document'])],
            'related_id' => ['required', 'integer', 'min:1'],
        ]);
        $collection = $input['collection'];
        $id = $input['related_id'];
        $parent = $this->parent($collection, $id);
        $this->authorizeManage($request, $collection, $parent);
        $image = in_array($collection, ['notice_banner', 'profile', 'beneficiary', 'project_gallery'], true);
        $limit = $collection === 'profile' ? 2048 : ($image ? 5120 : 10240);
        $request->validate(['file' => ['required', 'file', 'max:'.$limit, 'mimetypes:'.($image ? 'image/jpeg,image/png,image/webp' : 'image/jpeg,image/png,image/webp,application/pdf')]]);
        // Notice media stays private until publication, including banners for public notices.
        $disk = $collection === 'profile' ? 'public' : 'local';
        $file = $request->file('file');
        $path = $file->store($collection.'/'.$id, $disk);
        abort_unless($path, 500, 'The file could not be stored.');
        $media = MediaFile::create([
            'file_name' => basename($path), 'file_path' => $path, 'file_type' => $file->getMimeType(),
            'file_size' => $file->getSize(), 'disk' => $disk, 'uploaded_by' => $request->user()->id,
            'original_name' => $file->getClientOriginalName(), 'collection' => $collection, 'related_id' => $id,
        ]);
        if ($collection === 'notice_banner') {
            $old = $parent->featured_image ? MediaFile::find($parent->featured_image) : null;
            $parent->update(['featured_image' => (string) $media->id]);
            if ($old) {
                $old->delete();
                Storage::disk($old->disk)->delete($old->file_path);
            }
        } elseif ($collection === 'profile') {
            $parent->update(['profile_image' => $path]);
        } elseif ($collection === 'beneficiary') {
            $parent->update(['beneficiary_image' => (string) $media->id]);
        }
        RecordActivity::add($request, 'media', 'uploaded', null, ['media_id' => $media->id, 'collection' => $collection, 'related_id' => $id]);

        return response()->json($this->present($media), 201);
    }

    public function publicIndex(Request $request): JsonResponse
    {
        $data = $request->validate([
            'collection' => ['required', Rule::in(['notice_attachment', 'project_gallery'])],
            'related_id' => ['required', 'integer'],
        ]);
        $parent = $this->parent($data['collection'], $data['related_id']);
        abort_unless($this->publiclyVisible($data['collection'], $parent), 404);

        return response()->json(MediaFile::where('collection', $data['collection'])->where('related_id', $data['related_id'])->get()->map(fn ($media) => $this->present($media, true)));
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['collection' => ['required', 'string'], 'related_id' => ['required', 'integer']]);
        abort_unless(in_array($data['collection'], ['notice_banner', 'notice_attachment', 'profile', 'beneficiary', 'project_gallery', 'project_document', 'member_document'], true), 422);
        $parent = $this->parent($data['collection'], $data['related_id']);
        $this->authorizeRead($request, $data['collection'], $parent);

        return response()->json(MediaFile::where('collection', $data['collection'])->where('related_id', $data['related_id'])->get()->map(fn ($media) => $this->present($media)));
    }

    public function publicShow(MediaFile $media): StreamedResponse
    {
        $parent = $this->parent($media->collection, $media->related_id);
        abort_unless($this->publiclyVisible($media->collection, $parent), 404);

        return $this->stream($media);
    }

    public function show(Request $request, MediaFile $media): StreamedResponse
    {
        $parent = $this->parent($media->collection, $media->related_id);
        $this->authorizeRead($request, $media->collection, $parent);

        return $this->stream($media);
    }

    public function destroy(Request $request, MediaFile $media): JsonResponse
    {
        $parent = $this->parent($media->collection, $media->related_id);
        $this->authorizeManage($request, $media->collection, $parent);
        if ($media->collection === 'notice_banner' && $parent->featured_image === (string) $media->id) {
            $parent->update(['featured_image' => null]);
        } elseif ($media->collection === 'profile' && $parent->profile_image === $media->file_path) {
            $parent->update(['profile_image' => null]);
        } elseif ($media->collection === 'beneficiary' && $parent->beneficiary_image === (string) $media->id) {
            $parent->update(['beneficiary_image' => null]);
        }
        $media->delete();
        Storage::disk($media->disk)->delete($media->file_path);
        RecordActivity::add($request, 'media', 'deleted', null, ['media_id' => $media->id]);

        return response()->json(['message' => 'Media removed.']);
    }

    private function parent(string $collection, int $id): Notice|Member|CharityProject
    {
        return match ($collection) {
            'notice_banner', 'notice_attachment' => Notice::findOrFail($id),
            'profile', 'member_document' => Member::findOrFail($id),
            'beneficiary', 'project_gallery', 'project_document' => CharityProject::findOrFail($id),
            default => abort(404),
        };
    }

    private function authorizeManage(Request $request, string $collection, Notice|Member|CharityProject $parent): void
    {
        $user = $request->user();
        $allowed = match ($collection) {
            'notice_banner', 'notice_attachment' => ($user->can('edit-notices') || $parent->status === 'draft' && $parent->created_by === $user->id && $user->can('create-notices')) && $parent->status !== 'archived',
            'profile' => $parent->user_id === $user->id || $user->can('edit-members'),
            'member_document' => $user->can('manage-member-documents'),
            'beneficiary', 'project_gallery' => $user->can('manage-project-gallery') || $user->can('edit-projects'),
            'project_document' => $user->can('manage-project-documents'),
        };
        abort_unless($allowed, 403);
    }

    private function authorizeRead(Request $request, string $collection, Notice|Member|CharityProject $parent): void
    {
        $user = $request->user();
        if ($this->publiclyVisible($collection, $parent)) {
            return;
        }
        $allowed = match ($collection) {
            'notice_banner', 'notice_attachment' => $user->can('publish-notices') || ($parent->status === 'draft' && $parent->created_by === $user->id) || $parent->isLive() && $user->can('view-notices') && ($parent->visibility === 'members' || $parent->visibility === 'committee' && $user->hasRole('Committee Member')),
            'profile' => $parent->user_id === $user->id || $user->can('view-member-details'),
            'member_document' => $parent->user_id === $user->id || $user->can('manage-member-documents'),
            'beneficiary', 'project_gallery' => $user->can('edit-projects') || in_array($parent->project_status, ['running', 'completed'], true) && ($parent->visibility === 'members' || $parent->visibility === 'committee' && $user->hasRole('Committee Member')),
            'project_document' => $user->can('manage-project-documents'),
        };
        abort_unless($allowed, 403);
    }

    private function publiclyVisible(string $collection, Notice|Member|CharityProject $parent): bool
    {
        return match ($collection) {
            'profile' => true,
            'notice_banner', 'notice_attachment' => $parent->visibility === 'public' && $parent->isLive(),
            'beneficiary', 'project_gallery' => $parent->visibility === 'public' && in_array($parent->project_status, ['running', 'completed'], true),
            default => false,
        };
    }

    private function stream(MediaFile $media): StreamedResponse
    {
        abort_unless(Storage::disk($media->disk)->exists($media->file_path), 404);

        return Storage::disk($media->disk)->response($media->file_path, $media->original_name, [
            'Content-Type' => $media->file_type,
            'Content-Disposition' => 'inline; filename="'.str_replace(['"', "\r", "\n"], '', basename($media->original_name ?: $media->file_name)).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function present(MediaFile $media, bool $public = false): array
    {
        return [
            'id' => $media->id, 'collection' => $media->collection, 'related_id' => $media->related_id,
            'original_name' => $media->original_name, 'file_type' => $media->file_type, 'file_size' => $media->file_size,
            'created_at' => $media->created_at, 'url' => ($public ? '/api/v1/public/media/' : '/api/v1/media/').$media->id,
        ];
    }
}
