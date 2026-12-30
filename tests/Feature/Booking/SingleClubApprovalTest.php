<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\Club;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** With only one club, an admin's approval always counts for everyone. */
class SingleClubApprovalTest extends TestCase
{
    use RefreshDatabase;

    private Club $tsv;

    private User $admin;

    private Room $shared;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        $this->tsv = Club::query()->create(['name' => 'TSV', 'color' => '#0ea5e9']);
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['role' => 'admin', 'club_id' => $this->tsv->id])->save();
        $this->shared = Room::query()->create(['name' => 'Saal', 'color' => '#000000']);
        $this->actingAs($this->admin);
    }

    private function pending(): Booking
    {
        $booking = Booking::query()->create(['title' => 'Termin', 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHour()]);
        $booking->rooms()->sync([$this->shared->id]);

        return $booking;
    }

    public function test_frontend_knows_whether_there_are_several_clubs(): void
    {
        $this->get(route('approvals.index'))->assertInertia(fn ($p) => $p->where('severalClubs', false));
        Club::query()->create(['name' => 'Chor', 'color' => '#e11d48']);
        $this->get(route('approvals.index'))->assertInertia(fn ($p) => $p->where('severalClubs', true));
    }

    public function test_admin_approves_without_flag(): void
    {
        $booking = $this->pending();

        $this->post(route('approvals.approve', $booking))->assertSessionHasNoErrors();

        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_booking_is_not_stuck_after_the_other_club_was_deleted(): void
    {
        $chor = Club::query()->create(['name' => 'Chor', 'color' => '#e11d48']);
        $booking = $this->pending();
        $this->post(route('approvals.approve', $booking));
        $this->assertSame('pending', $booking->fresh()->status);

        $chor->delete();
        $this->post(route('approvals.approve', $booking))->assertSessionHasNoErrors();

        $this->assertSame('confirmed', $booking->fresh()->status);
    }
}
