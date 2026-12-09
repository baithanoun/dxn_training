<?php

namespace Tests\Feature;

use App\Models\AnalyticsEvent;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsPruneCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_deletes_events_older_than_the_retention_window(): void
    {
        Setting::updateOrCreate(['key' => 'analytics_retention_days'], ['value' => 30]);

        $old = AnalyticsEvent::create(['event_name' => 'app_opened', 'created_at' => now()->subDays(31)]);
        $recent = AnalyticsEvent::create(['event_name' => 'app_opened', 'created_at' => now()->subDays(29)]);

        $this->artisan('analytics:prune')->assertExitCode(0);

        $this->assertDatabaseMissing('analytics_events', ['id' => $old->id]);
        $this->assertDatabaseHas('analytics_events', ['id' => $recent->id]);
    }

    public function test_days_option_overrides_the_setting(): void
    {
        Setting::updateOrCreate(['key' => 'analytics_retention_days'], ['value' => 365]);

        $old = AnalyticsEvent::create(['event_name' => 'app_opened', 'created_at' => now()->subDays(10)]);
        $new = AnalyticsEvent::create(['event_name' => 'app_opened', 'created_at' => now()->subDay()]);

        $this->artisan('analytics:prune', ['--days' => 5])->assertExitCode(0);

        $this->assertDatabaseMissing('analytics_events', ['id' => $old->id]);
        $this->assertDatabaseHas('analytics_events', ['id' => $new->id]);
    }
}
