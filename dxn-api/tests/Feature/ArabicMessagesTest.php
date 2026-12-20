<?php

namespace Tests\Feature;

use App\Models\Level;
use App\Models\Section;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ArabicMessagesTest extends TestCase
{
    use RefreshDatabase;

    private function assertArabic(string $text): void
    {
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $text);
        $this->assertDoesNotMatchRegularExpression('/\b(field|the|must|errors?)\b/i', $text);
    }

    private function assertArabicErrors(TestResponse $response): void
    {
        $response->assertStatus(422);
        $this->assertArabic($response->json('message'));
        foreach (Arr::flatten($response->json('errors')) as $message) {
            $this->assertArabic($message);
        }
    }

    public function test_no_english_user_messages_in_http_code(): void
    {
        $patterns = [
            '/\'message\' => \'[A-Za-z]/',
            '/errors\(\)->add\([^;]*, \'[A-Za-z]/',
            '/=> \[\'[A-Z][a-z]+ /',
            '/withMessages\(\[\'\w+\' => \'[A-Za-z]/',
        ];
        $found = [];
        foreach (File::allFiles(app_path('Http')) as $file) {
            // Analytics payload errors are for the app's developer; no screen shows them.
            if ($file->getFilename() === 'EventController.php') {
                continue;
            }
            foreach (file($file->getPathname()) as $n => $line) {
                foreach ($patterns as $pattern) {
                    if (preg_match($pattern, $line)) {
                        $found[] = $file->getFilename().':'.($n + 1).' '.trim($line);
                    }
                }
            }
        }

        $this->assertSame([], array_values(array_unique($found)));
    }

    public function test_arabic_validation_file_covers_every_framework_key(): void
    {
        $lines = fn (string $path) => Arr::dot(Arr::except(require $path, ['custom', 'attributes']));
        $english = $lines(base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php'));
        $arabic = $lines(lang_path('ar/validation.php'));
        $placeholders = function (string $line): array {
            preg_match_all('/:[a-z]+/', $line, $m);
            $names = array_unique($m[0]);
            sort($names);

            return $names;
        };

        $this->assertSame([], array_values(array_diff(array_keys($english), array_keys($arabic))));
        foreach ($english as $key => $line) {
            $this->assertSame($placeholders($line), $placeholders($arabic[$key]), $key);
            $this->assertArabic($arabic[$key]);
        }
    }

    public function test_validation_errors_are_arabic(): void
    {
        $this->assertArabicErrors($this->postJson('/api/auth/login', []));
        $this->assertArabicErrors($this->postJson('/api/auth/register', ['joinCode' => 'dxn', 'email' => 'not-an-email', 'password' => '1']));

        $section = Section::create(['title' => 'S', 'order_index' => 1, 'status' => 'published']);
        $skill = Skill::create(['section_id' => $section->id, 'title' => 'K', 'order_index' => 1, 'status' => 'published']);
        $level = Level::create(['skill_id' => $skill->id, 'title' => 'L', 'type' => 'quiz', 'order_index' => 1, 'status' => 'draft']);
        $this->actingAs(User::factory()->create(['role' => 'admin']), 'sanctum');

        $this->assertArabicErrors($this->postJson('/api/admin/users', []));
        $this->assertArabicErrors($this->postJson('/api/admin/sections', []));
        $this->assertArabicErrors($this->putJson("/api/admin/levels/{$level->id}/rounds", ['rounds' => [['prompt' => '', 'options' => []]]]));
        $this->assertArabicErrors($this->postJson('/api/admin/reorder', ['type' => 'sections', 'ids' => ['999']]));
    }

    public function test_field_names_are_arabic(): void
    {
        $response = $this->postJson('/api/auth/login', ['login' => 'a@b.c']);

        $this->assertSame('حقل كلمة المرور مطلوب.', $response->json('errors.password.0'));
    }

    public function test_login_failure_is_arabic(): void
    {
        $this->postJson('/api/auth/login', ['login' => 'nobody@test.com', 'password' => 'wrong-password'])
            ->assertStatus(401)
            ->assertJsonPath('message', 'بيانات الدخول غير صحيحة');
    }

    public function test_framework_errors_are_arabic(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized()->assertJsonPath('message', 'انتهت الجلسة. سجّل الدخول من جديد.');
        $this->getJson('/api/no-such-route')->assertNotFound()->assertJsonPath('message', 'العنصر المطلوب غير موجود.');
        $this->actingAs(User::factory()->create(['role' => 'trainee']), 'sanctum')
            ->getJson('/api/admin/content/tree')->assertForbidden()->assertJsonPath('message', 'لا تملك صلاحية لهذا الإجراء.');
    }

    public function test_throttled_request_is_arabic_and_keeps_retry_after(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/register', []);
        }

        $response = $this->postJson('/api/auth/register', [])->assertStatus(429)
            ->assertJsonPath('message', 'محاولات كثيرة. انتظر قليلاً ثم أعد المحاولة.');
        $this->assertNotNull($response->headers->get('Retry-After'));
    }
}
