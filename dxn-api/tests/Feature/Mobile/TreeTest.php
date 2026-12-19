<?php

namespace Tests\Feature\Mobile;

use App\Models\CardMedia;
use App\Models\LessonCard;
use App\Models\Level;
use App\Models\RoundOption;
use App\Models\Section;
use App\Models\Skill;
use App\Models\User;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TreeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContentSeeder::class);
        $this->actingAs(User::factory()->create(['role' => 'trainee']), 'sanctum');
    }

    public function test_tree_returns_only_published_with_exact_keys(): void
    {
        $draftSection = Section::create(['title' => 'Draft section', 'order_index' => 99, 'status' => 'draft']);
        $draftSkill = Skill::create(['section_id' => $draftSection->id, 'title' => 'Draft skill', 'order_index' => 1, 'status' => 'draft']);
        Level::create(['skill_id' => $draftSkill->id, 'title' => 'Draft level', 'type' => 'quiz', 'order_index' => 1, 'status' => 'draft']);

        $tree = $this->getJson('/api/sections/tree')
            ->assertOk()
            ->assertJsonCount(5)
            ->json();

        $section = $tree[0];
        $this->assertSame(
            ['id', 'title', 'orderIndex', 'bagId', 'description', 'certificateTitle', 'requiredSectionId', 'skills'],
            array_keys($section)
        );
        $this->assertIsString($section['id']);
        $this->assertIsString($section['skills'][0]['id']);

        $skill = $section['skills'][0];
        $this->assertSame(['id', 'title', 'orderIndex', 'levels'], array_keys($skill));

        $level = $skill['levels'][0];
        $this->assertSame(
            ['id', 'title', 'orderIndex', 'xpReward', 'passThreshold', 'type', 'cards', 'rounds'],
            array_keys($level)
        );
        $this->assertIsString($level['id']);
        $this->assertIsString($level['cards'][0]['id']);
        $this->assertSame(['id', 'title', 'body', 'tip', 'mediaUrl', 'media', 'orderIndex'], array_keys($level['cards'][0]));

        $round = $level['rounds'][0];
        $this->assertSame(['id', 'prompt', 'initialTrust', 'options'], array_keys($round));
        $this->assertIsString($round['id']);
        $this->assertSame(
            ['id', 'text', 'isCorrect', 'isNeutral', 'trustImpact', 'feedback', 'xpBonus'],
            array_keys($round['options'][0])
        );
        $this->assertIsString($round['options'][0]['id']);
        $this->assertIsBool($round['options'][0]['isCorrect']);
        $this->assertIsBool($round['options'][0]['isNeutral']);

        $ids = collect($tree)->flatMap(fn ($s) => $s['skills'])->flatMap(fn ($k) => $k['levels'])->pluck('id')->all();
        $this->assertNotContains((string) Level::where('status', 'draft')->firstOrFail()->id, $ids);
    }

    public function test_tree_hides_trashed_level(): void
    {
        $level = Section::where('order_index', 1)->firstOrFail()
            ->skills()->where('order_index', 1)->firstOrFail()
            ->levels()->where('order_index', 1)->firstOrFail();
        $level->delete();

        $tree = $this->getJson('/api/sections/tree')->assertOk()->json();
        $ids = collect($tree)->flatMap(fn ($s) => $s['skills'])->flatMap(fn ($k) => $k['levels'])->pluck('id')->all();

        $this->assertCount(10, $ids);
        $this->assertNotContains((string) $level->id, $ids);
    }

    public function test_tree_media_url_relative_becomes_absolute(): void
    {
        $card = LessonCard::firstOrFail();
        $card->media()->create([
            'type' => CardMedia::TYPE_IMAGE,
            'url' => '/content-images/x.png',
            'order_index' => 0,
        ]);

        $tree = $this->getJson('/api/sections/tree')->assertOk()->json();
        $mediaUrl = $this->mediaUrlForCard($tree, $card);

        $this->assertNotNull($mediaUrl);
        $this->assertStringStartsWith('http', $mediaUrl);
        $this->assertStringEndsWith('/content-images/x.png', $mediaUrl);
    }

    public function test_tree_media_url_absolute_unchanged(): void
    {
        $card = LessonCard::firstOrFail();
        $card->media()->create([
            'type' => CardMedia::TYPE_IMAGE,
            'url' => 'https://cdn.example.org/x.png',
            'order_index' => 0,
        ]);

        $tree = $this->getJson('/api/sections/tree')->assertOk()->json();

        $this->assertSame('https://cdn.example.org/x.png', $this->mediaUrlForCard($tree, $card));
    }

    public function test_tree_media_url_null_stays_null(): void
    {
        $card = LessonCard::firstOrFail();

        $tree = $this->getJson('/api/sections/tree')->assertOk()->json();

        $this->assertNull($this->mediaUrlForCard($tree, $card));
    }

    private function mediaUrlForCard(array $tree, LessonCard $card): mixed
    {
        $returnedCard = collect($tree)
            ->flatMap(fn ($s) => $s['skills'])
            ->flatMap(fn ($k) => $k['levels'])
            ->flatMap(fn ($l) => $l['cards'])
            ->firstWhere('id', (string) $card->id);

        $this->assertNotNull($returnedCard);

        $media = $returnedCard['media'] ?? [];

        return $media[0]['url'] ?? null;
    }

    public function test_tree_sends_empty_string_for_null_option_feedback(): void
    {
        $option = RoundOption::firstOrFail();
        $option->forceFill(['feedback' => null])->save();

        $tree = $this->getJson('/api/sections/tree')->assertOk()->json();
        $returned = collect($tree)
            ->flatMap(fn ($s) => $s['skills'])
            ->flatMap(fn ($k) => $k['levels'])
            ->flatMap(fn ($l) => $l['rounds'])
            ->flatMap(fn ($r) => $r['options'])
            ->firstWhere('id', (string) $option->id);

        $this->assertNotNull($returned);
        $this->assertSame('', $returned['feedback']);
    }

    public function test_section_without_description_or_certificate_title_sends_empty_strings(): void
    {
        $section = Section::create(['title' => 'قسم بلا وصف', 'order_index' => 1, 'status' => 'published']);
        $user = User::factory()->create(['role' => 'trainee']);

        $tree = $this->actingAs($user, 'sanctum')->getJson('/api/sections/tree')->assertOk()->json();
        $mine = collect($tree)->firstWhere('id', (string) $section->id);
        $this->assertSame('', $mine['description']);
        $this->assertSame('', $mine['certificateTitle']);
    }
}
