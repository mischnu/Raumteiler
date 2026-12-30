<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WholeHouseColorTest extends TestCase
{
    use RefreshDatabase;

    private function settings(array $overrides = []): array
    {
        return array_merge([
            'house_name' => 'Vereinsheim',
            'request_retention_days' => 180,
            'max_booking_days_ahead' => 730,
            'whole_house_color' => '#0d9488',
            'holiday_source' => 'offline',
            'holiday_region' => 'DE-BY',
        ], $overrides);
    }

    public function test_admin_sets_whole_house_color_and_calendar_uses_it(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        Booking::query()->create([
            'title' => 'Sommerfest', 'status' => 'confirmed', 'is_whole_house' => true, 'is_title_public' => true,
            'starts_at' => now()->addDay()->setTime(14, 0), 'ends_at' => now()->addDay()->setTime(22, 0),
        ]);
        $range = ['start' => now()->toIso8601String(), 'end' => now()->addWeek()->toIso8601String()];

        // Standard: Violett
        $this->getJson(route('public.events', $range))->assertJsonPath('0.color', '#7c3aed');

        $this->actingAs($admin)->put(route('admin.settings.update'), $this->settings())->assertSessionHasNoErrors();

        $this->assertSame('#0d9488', Setting::get('whole_house_color'));
        $this->getJson(route('public.events', $range))->assertJsonPath('0.color', '#0d9488');
        $this->get('/')->assertInertia(fn ($page) => $page->where('wholeHouseColor', '#0d9488'));
    }

    public function test_invalid_color_is_rejected(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        $this->actingAs($admin)->put(route('admin.settings.update'), $this->settings(['whole_house_color' => 'lila']))
            ->assertSessionHasErrors('whole_house_color');
    }
}
