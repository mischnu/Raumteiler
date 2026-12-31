<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get('/dashboard');
        $response->assertRedirect('/login');
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get('/dashboard');
        $response->assertStatus(200);
    }

    public function test_own_bookings_are_counted_beyond_the_list_and_without_past_or_rejected_ones(): void
    {
        $user = User::factory()->create();
        $book = fn (string $status, int $days) => Booking::create([
            'title' => 'Probe', 'status' => $status, 'created_by' => $user->id,
            'starts_at' => now()->addDays($days), 'ends_at' => now()->addDays($days)->addHour(),
        ]);
        foreach (range(1, 7) as $days) {
            $book(Booking::STATUS_CONFIRMED, $days);
        }
        foreach (range(8, 10) as $days) {
            $book(Booking::STATUS_PENDING, $days);
        }
        $book(Booking::STATUS_REJECTED, 11);
        $book(Booking::STATUS_PENDING, -5);

        $this->actingAs($user)->get('/dashboard')->assertInertia(fn ($page) => $page
            ->where('stats.myBookings', 10)
            ->where('stats.myPending', 3)
            ->has('mine', 8));
    }
}
