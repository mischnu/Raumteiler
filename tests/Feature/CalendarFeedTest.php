<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingRequest;
use App\Models\Club;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarFeedTest extends TestCase
{
    use RefreshDatabase;

    private Club $schuetzen;

    private Club $musik;

    private Room $sportraum;

    private Room $saal;

    private Room $bar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->schuetzen = Club::query()->create(['name' => 'Schützenverein', 'short_name' => 'Schützen']);
        $this->musik = Club::query()->create(['name' => 'Musikverein', 'short_name' => 'Musikanten']);
        $this->sportraum = Room::query()->create(['name' => 'Sportraum', 'color' => '#059669', 'club_id' => $this->schuetzen->id]);
        $this->saal = Room::query()->create(['name' => 'Saal', 'color' => '#2563eb', 'club_id' => $this->musik->id]);
        $this->bar = Room::query()->create(['name' => 'Bar', 'color' => '#d97706']);
    }

    /**
     * @param  list<Room>  $rooms
     * @param  array<string, mixed>  $extra
     */
    private function booking(string $title, array $rooms, string $status = 'confirmed', array $extra = []): Booking
    {
        $start = CarbonImmutable::now()->addDays(3)->setTime(18, 0);
        $b = Booking::query()->create([
            'title' => $title, 'status' => $status, 'starts_at' => $start, 'ends_at' => $start->addHours(2),
            'is_whole_house' => $rooms === [], ...$extra,
        ]);
        $b->rooms()->sync(collect($rooms)->pluck('id'));

        return $b;
    }

    private function member(Club $club, string $role = User::ROLE_MEMBER): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'club_id' => $club->id])->save();

        return $user;
    }

    public function test_public_feed_matches_public_view(): void
    {
        $this->booking('Übungsschießen', [$this->sportraum], extra: ['is_title_public' => true, 'internal_note' => 'Geheim']);
        $this->booking('Vorstandssitzung', [$this->saal]);
        $this->booking('Vereinsfest', [], extra: ['is_title_public' => true]);
        $this->booking('Abgesagt', [$this->bar], 'cancelled', ['is_title_public' => true]);
        $request = BookingRequest::query()->create(['name' => 'Gast', 'email' => 'gast@example.org', 'purpose' => 'Feier', 'starts_at' => now(), 'ends_at' => now()->addHour(), 'privacy_accepted_at' => now()]);
        $this->booking('Gast-Feier', [$this->bar], 'pending', ['booking_request_id' => $request->id, 'contact_email' => 'gast@example.org']);

        $ics = $this->get(route('feeds.public'))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')
            ->assertHeaderMissing('Set-Cookie')
            ->getContent();

        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $ics);
        $this->assertStringContainsString('SUMMARY:Übungsschießen – Sportraum', $ics);
        $this->assertStringContainsString('SUMMARY:Belegt – Saal', $ics);
        $this->assertStringContainsString('SUMMARY:Vereinsfest – Ganzes Vereinsheim', $ics);
        $this->assertStringContainsString('LOCATION:Sportraum', $ics);
        foreach (['Vorstandssitzung', 'Geheim', 'Abgesagt', 'Gast-Feier', 'gast@example.org', 'DESCRIPTION'] as $secret) {
            $this->assertStringNotContainsString($secret, $ics);
        }
        $this->assertSame(3, substr_count($ics, 'BEGIN:VEVENT'));
    }

    public function test_club_feed_contains_own_shared_and_whole_house_bookings_with_details(): void
    {
        $creator = $this->member($this->schuetzen);
        $creator->forceFill(['name' => 'Georg Schmitz'])->save();
        $this->booking('Generalversammlung', [$this->sportraum, $this->bar], extra: ['created_by' => $creator->id, 'internal_note' => 'Kasse mitbringen', 'attendees' => 40]);
        $this->booking('Probe', [$this->saal]);
        $this->booking('Vereinsfest', []);
        $this->booking('Spieleabend', [$this->bar], 'pending', ['created_by' => $creator->id]);
        $this->booking('Storniert', [$this->sportraum], 'cancelled');

        $ics = $this->get(route('feeds.club', $this->schuetzen->feed_token))->assertOk()->getContent();
        $unfolded = str_replace("\r\n ", '', $ics);

        $this->assertStringContainsString('X-WR-CALNAME:', $ics);
        $this->assertStringContainsString('SUMMARY:Generalversammlung – Sportraum\, Bar', $unfolded);
        $this->assertStringContainsString('Gebucht von: Georg Schmitz (Schützen)', $unfolded);
        $this->assertStringContainsString('Interne Notiz: Kasse mitbringen', $unfolded);
        $this->assertStringContainsString('Personen: 40', $unfolded);
        $this->assertStringContainsString('SUMMARY:Vereinsfest – Ganzes Vereinsheim', $unfolded);
        $this->assertStringContainsString('SUMMARY:[Vorgemerkt] Spieleabend – Bar', $unfolded);
        $this->assertStringContainsString('STATUS:TENTATIVE', $unfolded);
        $this->assertStringContainsString('Zustimmung fehlt noch von: Schützen\, Musikanten', $unfolded);
        $this->assertStringNotContainsString('Probe', $unfolded, 'Termine in Räumen des anderen Vereins gehören nicht hinein');
        $this->assertStringNotContainsString('Storniert', $unfolded);
    }

    public function test_club_feed_shows_guest_name_but_no_contact_details(): void
    {
        $request = BookingRequest::query()->create(['name' => 'Ellen Extern', 'email' => 'elex@example.com', 'phone' => '030 23125 123', 'purpose' => 'Geburtstagsfeier', 'starts_at' => now(), 'ends_at' => now()->addHour(), 'privacy_accepted_at' => now()]);
        $this->booking('Geburtstagsfeier', [$this->bar], extra: [
            'booking_request_id' => $request->id, 'contact_name' => 'Ellen Extern', 'contact_email' => 'elex@example.com', 'contact_phone' => '030 23125 123', 'price' => 75,
        ]);

        $ics = str_replace("\r\n ", '', $this->get(route('feeds.club', $this->musik->feed_token))->assertOk()->getContent());

        $this->assertStringContainsString('SUMMARY:Geburtstagsfeier (extern) – Bar', $ics);
        $this->assertStringContainsString('Gebucht von: Ellen Extern (extern)', $ics);
        $this->assertStringContainsString('Preis: 75\\,00 €', $ics); // Komma wird in iCal maskiert
        foreach (['elex@example.com', '030 23125'] as $contact) {
            $this->assertStringNotContainsString($contact, $ics);
        }

        // Nach der DSGVO-Bereinigung steht nur noch „Gast“ im Feed
        $request->anonymize();
        $ics = str_replace("\r\n ", '', $this->get(route('feeds.club', $this->musik->feed_token))->getContent());
        $this->assertStringContainsString('Gebucht von: Gast (extern)', $ics);
        $this->assertStringNotContainsString('Ellen', $ics);
    }

    public function test_unknown_token_is_not_found(): void
    {
        $this->get('/kalender/'.str_repeat('a', 40).'.ics')->assertNotFound();
        $this->get('/kalender/kurz.ics')->assertNotFound();
    }

    public function test_long_lines_are_folded_without_breaking_utf8(): void
    {
        $this->booking(str_repeat('Übungsschießen mit Grillabend ', 5), [$this->sportraum], extra: ['is_title_public' => true]);

        $ics = $this->get(route('feeds.public'))->getContent();

        foreach (explode("\r\n", $ics) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
            $this->assertTrue(mb_check_encoding($line, 'UTF-8'));
        }
    }

    public function test_members_see_only_their_club_feed_and_admins_all(): void
    {
        $member = $this->member($this->schuetzen);
        $this->actingAs($member)->get(route('calendar-feeds.edit'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('settings/Calendar')
                ->has('clubs', 1)
                ->where('clubs.0.url', route('feeds.club', $this->schuetzen->feed_token))
                ->where('clubs.0.can_regenerate', false)
                ->where('publicUrl', route('feeds.public')));

        $admin = User::factory()->create();
        $admin->forceFill(['role' => User::ROLE_ADMIN])->save();
        $this->actingAs($admin)->get(route('calendar-feeds.edit'))
            ->assertInertia(fn ($page) => $page->has('clubs', 2)->where('clubs.1.can_regenerate', true));
    }

    public function test_only_own_approvers_and_admins_can_regenerate(): void
    {
        $old = $this->schuetzen->feed_token;

        $this->actingAs($this->member($this->schuetzen))->post(route('calendar-feeds.regenerate', $this->schuetzen))->assertForbidden();
        $this->actingAs($this->member($this->musik, User::ROLE_APPROVER))->post(route('calendar-feeds.regenerate', $this->schuetzen))->assertForbidden();
        $this->assertSame($old, $this->schuetzen->fresh()->feed_token);

        $this->actingAs($this->member($this->schuetzen, User::ROLE_APPROVER))->post(route('calendar-feeds.regenerate', $this->schuetzen))->assertRedirect();
        $new = $this->schuetzen->fresh()->feed_token;
        $this->assertNotSame($old, $new);
        $this->get("/kalender/{$old}.ics")->assertNotFound();
        $this->get("/kalender/{$new}.ics")->assertOk();
    }
}
