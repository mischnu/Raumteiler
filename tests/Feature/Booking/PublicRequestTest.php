<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\BookingRequest;
use App\Models\Room;
use App\Models\User;
use App\Notifications\GuestRequestForApproversNotification;
use App\Notifications\GuestRequestReceivedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PublicRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();

        $this->admin = User::factory()->create();
        $this->admin->forceFill(['role' => 'admin'])->save();
        $this->member = User::factory()->create();
        $this->room = Room::query()->create(['name' => 'Saal', 'color' => '#2563eb', 'price_per_hour' => 20, 'price_per_day' => 100]);
    }

    private function request(array $overrides = []): array
    {
        $day = now()->addWeeks(2)->toDateString();

        return array_merge([
            'name' => 'Erika Muster',
            'email' => 'erika@example.org',
            'purpose' => 'Geburtstag',
            'room_ids' => [$this->room->id],
            'is_whole_house' => false,
            'start_date' => $day,
            'start_time' => '14:00',
            'end_date' => $day,
            'end_time' => '18:00',
            'privacy' => true,
            'website' => '',
            'form_token' => Crypt::encryptString((string) (time() - 30)),
        ], $overrides);
    }

    public function test_public_page_and_form_render(): void
    {
        $this->get('/')->assertOk();
        $this->get(route('public.request'))->assertOk();
    }

    public function test_public_events_hide_personal_data(): void
    {
        $b = Booking::query()->create([
            'title' => 'Geheime Sitzung', 'status' => 'confirmed', 'is_title_public' => false,
            'starts_at' => now()->addDay()->setTime(10, 0), 'ends_at' => now()->addDay()->setTime(12, 0),
            'contact_name' => 'Max Privat', 'contact_email' => 'max@example.org', 'created_by' => $this->admin->id,
        ]);
        $b->rooms()->sync([$this->room->id]);

        $response = $this->getJson(route('public.events', ['start' => now()->toIso8601String(), 'end' => now()->addWeek()->toIso8601String()]))->assertOk();

        $response->assertJsonPath('0.title', 'Belegt');
        $json = $response->getContent();
        $this->assertStringNotContainsString('Max Privat', $json);
        $this->assertStringNotContainsString('max@example.org', $json);
        $this->assertStringNotContainsString('Geheime', $json);
        $this->assertArrayNotHasKey('id', $response->json('0'));
    }

    public function test_public_title_is_shown_when_allowed(): void
    {
        Booking::query()->create([
            'title' => 'Sommerfest', 'status' => 'confirmed', 'is_title_public' => true, 'is_whole_house' => true,
            'starts_at' => now()->addDay()->setTime(10, 0), 'ends_at' => now()->addDay()->setTime(12, 0),
        ]);

        $this->getJson(route('public.events', ['start' => now()->toIso8601String(), 'end' => now()->addWeek()->toIso8601String()]))
            ->assertJsonPath('0.title', 'Sommerfest');
    }

    public function test_guest_can_submit_request_and_notifications_are_sent(): void
    {
        $this->post(route('public.request.store'), $this->request())->assertRedirect(route('public.request.thanks'));

        $req = BookingRequest::query()->sole();
        $this->assertSame(Booking::STATUS_PENDING, $req->booking->status);
        $this->assertEquals(80.0, (float) $req->price_estimate); // 4 Std. × 20 € < 100 € Tagessatz
        Notification::assertSentTo($this->admin, GuestRequestForApproversNotification::class);
        Notification::assertSentOnDemand(GuestRequestReceivedNotification::class);
    }

    public function test_honeypot_and_too_fast_submissions_are_rejected(): void
    {
        $this->post(route('public.request.store'), $this->request(['website' => 'http://spam']))->assertSessionHasErrors('website');
        $this->post(route('public.request.store'), $this->request(['form_token' => Crypt::encryptString((string) time())]))->assertSessionHasErrors('form_token');
        $this->post(route('public.request.store'), $this->request(['form_token' => 'manipuliert']))->assertSessionHasErrors('form_token');
        $this->post(route('public.request.store'), $this->request(['privacy' => false]))->assertSessionHasErrors('privacy');

        $this->assertSame(0, BookingRequest::query()->count());
    }

    public function test_request_for_occupied_slot_is_rejected(): void
    {
        $b = Booking::query()->create([
            'title' => 'Belegt', 'status' => 'pending',
            'starts_at' => now()->addWeeks(2)->setTime(15, 0), 'ends_at' => now()->addWeeks(2)->setTime(16, 0),
        ]);
        $b->rooms()->sync([$this->room->id]);

        $this->post(route('public.request.store'), $this->request())->assertSessionHasErrors('start_date');
    }
}
