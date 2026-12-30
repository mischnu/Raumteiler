<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PruneDataTest extends TestCase
{
    use RefreshDatabase;

    private function guestRequest(int $endedDaysAgo, ?string $bookingStatus): BookingRequest
    {
        $request = BookingRequest::query()->create([
            'name' => 'Erika Gast', 'email' => 'erika@example.org', 'purpose' => 'Feier',
            'starts_at' => now()->subDays($endedDaysAgo)->subHours(3), 'ends_at' => now()->subDays($endedDaysAgo),
            'privacy_accepted_at' => now()->subDays($endedDaysAgo + 10),
        ]);
        if ($bookingStatus) {
            Booking::query()->create([
                'booking_request_id' => $request->id, 'title' => 'Feier', 'status' => $bookingStatus,
                'starts_at' => $request->starts_at, 'ends_at' => $request->ends_at,
            ]);
        }

        return $request;
    }

    public function test_requests_are_anonymized_by_the_state_of_their_booking(): void
    {
        $answeredOld = $this->guestRequest(200, Booking::STATUS_CONFIRMED);
        $answeredRecent = $this->guestRequest(60, Booking::STATUS_REJECTED);
        $unansweredOld = $this->guestRequest(40, Booking::STATUS_PENDING);
        $unansweredRecent = $this->guestRequest(10, Booking::STATUS_PENDING);
        $withoutBooking = $this->guestRequest(200, null);

        $this->artisan('raumteiler:prune')->assertSuccessful();

        $this->assertNotNull($answeredOld->fresh()->anonymized_at);
        $this->assertNull($answeredRecent->fresh()->anonymized_at);
        $this->assertNotNull($unansweredOld->fresh()->anonymized_at);
        $this->assertNull($unansweredRecent->fresh()->anonymized_at);
        $this->assertNotNull($withoutBooking->fresh()->anonymized_at);
        $this->assertSame('gelöscht', $answeredOld->fresh()->name);
    }
}
