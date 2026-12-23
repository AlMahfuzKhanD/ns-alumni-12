<?php

namespace Tests\Feature;

use App\Models\CharityProject;
use App\Models\MediaFile;
use App\Models\Member;
use App\Models\Notice;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NoticeMediaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('local');
        Storage::fake('public');
    }

    private function notice(User $author, array $overrides = []): Notice
    {
        $id = $this->actingAs($author)->postJson('/api/v1/notices', [
            'notice_type' => 'notice', 'title' => 'Annual meeting', 'description' => 'Meeting details',
            'visibility' => 'public', ...$overrides,
        ])->assertCreated()->json('id');

        return Notice::findOrFail($id);
    }

    public function test_committee_draft_needs_admin_publication_and_visibility_follows_schedule(): void
    {
        $committee = User::factory()->create();
        $committee->assignRole('Committee Member');
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $member = User::factory()->create();
        $member->assignRole('Member');
        $notice = $this->notice($committee);
        $this->getJson('/api/v1/public/notices')->assertJsonCount(0, 'data');
        $this->postJson("/api/v1/notices/{$notice->id}/publish")->assertForbidden();
        $this->actingAs($member)->putJson("/api/v1/notices/{$notice->id}", ['title' => 'Hijacked'])->assertForbidden();
        $this->actingAs($admin)->postJson("/api/v1/notices/{$notice->id}/publish", ['published_at' => now()->addDay()->toDateTimeString()])->assertOk()->assertJsonPath('effective_status', 'scheduled');
        $this->getJson('/api/v1/public/notices')->assertJsonCount(0, 'data');
        $this->travel(2)->days();
        $this->getJson('/api/v1/public/notices')->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/notices/{$notice->id}/archive")->assertOk();
        $this->getJson('/api/v1/public/notices')->assertJsonCount(0, 'data');
    }

    public function test_members_and_committee_see_only_their_allowed_published_notices(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        foreach (['public', 'members', 'committee'] as $visibility) {
            $notice = $this->notice($admin, ['title' => ucfirst($visibility).' posting', 'visibility' => $visibility]);
            $this->postJson("/api/v1/notices/{$notice->id}/publish")->assertOk();
        }
        $member = User::factory()->create();
        $member->assignRole('Member');
        $committee = User::factory()->create();
        $committee->assignRole('Committee Member');
        $this->getJson('/api/v1/public/notices')->assertJsonCount(1, 'data');
        $this->actingAs($member)->getJson('/api/v1/notices')->assertJsonCount(2, 'data');
        $this->actingAs($committee)->getJson('/api/v1/notices')->assertJsonCount(3, 'data');
    }

    public function test_banner_stays_private_until_publication_and_medical_documents_remain_protected(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $notice = $this->notice($admin);
        $mediaId = $this->post('/api/v1/media', [
            'collection' => 'notice_banner', 'related_id' => $notice->id,
            'file' => UploadedFile::fake()->image('banner.png'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('id');
        $this->get("/api/v1/public/media/{$mediaId}")->assertNotFound();
        $this->postJson("/api/v1/notices/{$notice->id}/publish")->assertOk();
        $this->get("/api/v1/public/media/{$mediaId}")->assertOk();
        $this->assertSame('local', MediaFile::findOrFail($mediaId)->disk);
        $project = CharityProject::create([
            'project_code' => 'PR-1', 'title' => 'Medical help', 'slug' => 'medical-help',
            'project_type' => 'Health', 'beneficiary_name' => 'Person', 'beneficiary_type' => 'member',
            'target_amount' => 100, 'collected_amount' => 0, 'expense_amount' => 0,
            'short_description' => 'Help', 'full_description' => 'Help', 'start_date' => today(),
            'visibility' => 'public', 'project_status' => 'running', 'created_by' => $admin->id,
        ]);
        $documentId = $this->post('/api/v1/media', [
            'collection' => 'project_document', 'related_id' => $project->id,
            'file' => UploadedFile::fake()->create('medical.pdf', 20, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('id');
        $this->get("/api/v1/public/media/{$documentId}")->assertNotFound();
        $member = User::factory()->create();
        $member->assignRole('Member');
        $this->actingAs($member)->get("/api/v1/media/{$documentId}")->assertForbidden();
        $this->actingAs($admin)->get("/api/v1/media/{$documentId}")->assertOk();
    }

    public function test_expired_notice_and_attachments_are_no_longer_public(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $notice = $this->notice($admin);
        $mediaId = $this->post('/api/v1/media', [
            'collection' => 'notice_attachment', 'related_id' => $notice->id,
            'file' => UploadedFile::fake()->create('agenda.pdf', 20, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('id');
        $this->postJson("/api/v1/notices/{$notice->id}/publish", ['expires_at' => now()->addHour()->toDateTimeString()])->assertOk();
        $this->getJson('/api/v1/public/media?collection=notice_attachment&related_id='.$notice->id)->assertJsonCount(1);
        $this->get('/api/v1/public/media/'.$mediaId)->assertOk();
        $this->travel(2)->hours();
        $this->getJson('/api/v1/public/notices')->assertJsonCount(0, 'data');
        $this->get('/api/v1/public/media/'.$mediaId)->assertNotFound();
    }

    public function test_member_document_requires_owner_or_document_permission(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Member');
        $other = User::factory()->create();
        $other->assignRole('Member');
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $member = Member::create([
            'user_id' => $owner->id, 'full_name' => 'Member A', 'phone' => '01700000001',
            'batch_year' => 2012, 'membership_status' => 'active',
        ]);
        $documentId = $this->actingAs($admin)->post('/api/v1/media', [
            'collection' => 'member_document', 'related_id' => $member->id,
            'file' => UploadedFile::fake()->create('certificate.pdf', 20, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonMissingPath('file_path')->json('id');
        $this->get('/api/v1/public/media/'.$documentId)->assertNotFound();
        $this->actingAs($other)->get('/api/v1/media/'.$documentId)->assertForbidden();
        $this->actingAs($owner)->get('/api/v1/media/'.$documentId)->assertOk();
        $this->post('/api/v1/media', [
            'collection' => 'member_document', 'related_id' => $member->id,
            'file' => UploadedFile::fake()->create('other.pdf', 20, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_profile_image_is_public_and_only_owner_can_replace_it(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Member');
        $other = User::factory()->create();
        $other->assignRole('Member');
        $member = Member::create([
            'user_id' => $owner->id, 'full_name' => 'Member B', 'phone' => '01700000002',
            'batch_year' => 2012, 'membership_status' => 'active',
        ]);
        $this->actingAs($other)->post('/api/v1/media', [
            'collection' => 'profile', 'related_id' => $member->id,
            'file' => UploadedFile::fake()->image('avatar.png'),
        ], ['Accept' => 'application/json'])->assertForbidden();
        $id = $this->actingAs($owner)->post('/api/v1/media', [
            'collection' => 'profile', 'related_id' => $member->id,
            'file' => UploadedFile::fake()->image('avatar.png'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('id');
        $this->assertSame('public', MediaFile::findOrFail($id)->disk);
        $this->assertNotNull($member->fresh()->profile_image);
        $this->get('/api/v1/public/media/'.$id)->assertOk();
        $this->deleteJson('/api/v1/media/'.$id)->assertOk();
        $this->assertNull($member->fresh()->profile_image);
        $this->get('/api/v1/public/media/'.$id)->assertNotFound();
    }

    public function test_job_fields_and_upload_mime_are_validated(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $this->actingAs($admin)->postJson('/api/v1/notices', [
            'notice_type' => 'job', 'title' => 'Engineer', 'description' => 'Details',
        ])->assertUnprocessable()->assertJsonValidationErrors('details.company');
        $notice = $this->notice($admin);
        $this->post('/api/v1/media', [
            'collection' => 'notice_banner', 'related_id' => $notice->id,
            'file' => UploadedFile::fake()->create('malware.txt', 1, 'text/plain'),
        ], ['Accept' => 'application/json'])->assertUnprocessable();
    }
}
