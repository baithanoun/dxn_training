<?php

namespace Tests\Feature\Admin;

use App\Models\Level;
use App\Models\User;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_uploads_image_returns_url(): void
    {
        Storage::fake('public');

        $response = $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/admin/media', ['file' => UploadedFile::fake()->image('a.jpg')])
            ->assertCreated()
            ->assertJsonStructure(['url']);

        // Storage::fake yields a relative /storage URL; production APP_URL makes it absolute.
        $url = $response->json('url');
        $this->assertStringContainsString('/storage/media/', $url);
        $path = substr($url, strpos($url, '/storage/') + strlen('/storage/'));
        Storage::disk('public')->assertExists($path);
    }

    public function test_uploads_video_returns_type(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/admin/media', ['file' => UploadedFile::fake()->create('clip.mp4', 10, 'video/mp4')])
            ->assertCreated()
            ->assertJsonPath('type', 'video')
            ->assertJsonFragment(['type' => 'video']);
    }

    public function test_rejects_non_image(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/admin/media', ['file' => UploadedFile::fake()->create('evil.exe', 10, 'application/octet-stream')])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');
    }

    public function test_uploads_audio(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/admin/media', ['file' => UploadedFile::fake()->create('song.mp3', 100, 'audio/mpeg')])
            ->assertCreated()
            ->assertJsonPath('type', 'audio');
    }

    public function test_uploads_pdf(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/admin/media', ['file' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf')])
            ->assertCreated()
            ->assertJsonPath('type', 'pdf');
    }

    public function test_uploads_docx_sniffed_as_zip(): void
    {
        Storage::fake('public');

        // Real DOCX content sniffs as application/zip; extension decides the type.
        $response = $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/admin/media', ['file' => UploadedFile::fake()->create('doc.docx', 100, 'application/zip')])
            ->assertCreated()
            ->assertJsonPath('type', 'word');

        $this->assertStringEndsWith('.docx', $response->json('url'));
    }

    public function test_large_video_and_audio_are_accepted_but_pdf_over_20mb_is_not(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/admin/media', ['file' => UploadedFile::fake()->create('clip.mp4', 6000, 'video/mp4')])
            ->assertCreated()
            ->assertJsonPath('type', 'video');

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/admin/media', ['file' => UploadedFile::fake()->create('big.mp3', 21000, 'audio/mpeg')])
            ->assertCreated()
            ->assertJsonPath('type', 'audio');

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/admin/media', ['file' => UploadedFile::fake()->create('big.pdf', 21000, 'application/pdf')])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');
    }

    public function test_image_over_5mb_is_accepted(): void
    {
        Storage::fake('public');

        // Images are intentionally uncapped now (only PDF/Word keep a 20MB cap).
        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/admin/media', ['file' => UploadedFile::fake()->image('a.jpg')->size(6000)])
            ->assertCreated()
            ->assertJsonPath('type', 'image');
    }

    public function test_replacing_cards_deletes_unreferenced_media_file(): void
    {
        Storage::fake('public');
        $this->seed(ContentSeeder::class);
        $admin = $this->admin();
        $level = Level::firstOrFail();

        Storage::disk('public')->put('media/old.jpg', 'x');
        $url = Storage::disk('public')->url('media/old.jpg');
        $level->cards()->create(['title' => 'Old', 'body' => 'body', 'media_url' => $url, 'order_index' => 1]);

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/admin/levels/{$level->id}/cards", [
                'cards' => [['title' => 'New', 'body' => 'new body']],
            ])->assertOk();

        Storage::disk('public')->assertMissing('media/old.jpg');
    }

    public function test_kept_card_media_is_not_deleted(): void
    {
        Storage::fake('public');
        $this->seed(ContentSeeder::class);
        $admin = $this->admin();
        $level = Level::firstOrFail();

        Storage::disk('public')->put('media/keep.jpg', 'x');
        $url = Storage::disk('public')->url('media/keep.jpg');
        $level->cards()->create(['title' => 'Keep', 'body' => 'body', 'media_url' => $url, 'order_index' => 1]);

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/admin/levels/{$level->id}/cards", [
                'cards' => [['title' => 'Keep', 'body' => 'body', 'mediaUrl' => $url]],
            ])->assertOk();

        Storage::disk('public')->assertExists('media/keep.jpg');
    }

    public function test_media_shared_with_another_card_is_not_deleted(): void
    {
        Storage::fake('public');
        $this->seed(ContentSeeder::class);
        $admin = $this->admin();
        $level = Level::firstOrFail();
        $otherLevel = Level::where('id', '!=', $level->id)->firstOrFail();

        Storage::disk('public')->put('media/shared.jpg', 'x');
        $url = Storage::disk('public')->url('media/shared.jpg');
        $level->cards()->create(['title' => 'First', 'body' => 'body', 'media_url' => $url, 'order_index' => 1]);
        $otherLevel->cards()->create(['title' => 'Second', 'body' => 'body', 'media_url' => $url, 'order_index' => 1]);

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/admin/levels/{$level->id}/cards", [
                'cards' => [['title' => 'Replaced', 'body' => 'body']],
            ])->assertOk();

        Storage::disk('public')->assertExists('media/shared.jpg');
    }

    public function test_put_cards_saves_multiple_image_and_video_media(): void
    {
        Storage::fake('public');
        $this->seed(ContentSeeder::class);
        $admin = $this->admin();
        $level = Level::firstOrFail();

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/admin/levels/{$level->id}/cards", [
                'cards' => [[
                    'title' => 'Multi', 'body' => 'body',
                    'media' => [
                        ['type' => 'image', 'url' => url('/storage/media/a.jpg'), 'order_index' => 0],
                        ['type' => 'video', 'url' => url('/storage/media/b.mp4'), 'order_index' => 1],
                        ['type' => 'image', 'url' => url('/storage/media/c.jpg'), 'order_index' => 2],
                    ],
                ]],
            ])->assertOk()
            ->assertJsonPath('cards.0.media.0.type', 'image')
            ->assertJsonPath('cards.0.media.1.type', 'video')
            ->assertJsonPath('cards.0.media.1.url', url('/storage/media/b.mp4'))
            ->assertJsonPath('cards.0.media.2.type', 'image')
            ->assertJsonPath('cards.0.mediaUrl', url('/storage/media/a.jpg'));
    }

    public function test_put_cards_normalizes_youtube_urls(): void
    {
        Storage::fake('public');
        $this->seed(ContentSeeder::class);
        $admin = $this->admin();
        $level = Level::firstOrFail();

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/admin/levels/{$level->id}/cards", [
                'cards' => [[
                    'title' => 'YT', 'body' => 'body',
                    'media' => [
                        ['type' => 'youtube', 'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=42s', 'order_index' => 0],
                        ['type' => 'youtube', 'url' => 'https://youtu.be/abcdefghijk', 'order_index' => 1],
                        ['type' => 'youtube', 'url' => 'https://www.youtube.com/shorts/1234567890A', 'order_index' => 2],
                    ],
                ]],
            ])->assertOk()
            ->assertJsonPath('cards.0.media.0.type', 'youtube')
            ->assertJsonPath('cards.0.media.0.url', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ')
            ->assertJsonPath('cards.0.media.1.url', 'https://www.youtube-nocookie.com/embed/abcdefghijk')
            ->assertJsonPath('cards.0.media.2.url', 'https://www.youtube-nocookie.com/embed/1234567890A')
            ->assertJsonPath('cards.0.mediaUrl', null);
    }

    public function test_put_cards_rejects_invalid_youtube_url(): void
    {
        Storage::fake('public');
        $this->seed(ContentSeeder::class);
        $admin = $this->admin();
        $level = Level::firstOrFail();

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/admin/levels/{$level->id}/cards", [
                'cards' => [[
                    'title' => 'Bad', 'body' => 'body',
                    'media' => [['type' => 'youtube', 'url' => 'https://vimeo.com/12345', 'order_index' => 0]],
                ]],
            ])->assertStatus(422);
    }

    public function test_media_upload_disabled_returns_503(): void
    {
        config(['media.uploads_enabled' => false]);

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/admin/media', ['file' => UploadedFile::fake()->image('a.jpg')])
            ->assertStatus(503)
            ->assertJsonPath('message', 'رفع الصور غير مفعّل على هذا الخادم');
    }

    public function test_requires_admin(): void
    {
        Storage::fake('public');

        $this->postJson('/api/admin/media', ['file' => UploadedFile::fake()->image('a.jpg')])
            ->assertStatus(401);
        $this->actingAs(User::factory()->create(['role' => 'trainee']), 'sanctum')
            ->postJson('/api/admin/media', ['file' => UploadedFile::fake()->image('a.jpg')])
            ->assertStatus(403);
    }
}
