<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SortOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['role' => 'admin'])->save();
    }

    public function test_new_rooms_and_clubs_are_appended(): void
    {
        $a = Room::query()->create(['name' => 'Zeta', 'color' => '#000000']);
        $b = Room::query()->create(['name' => 'Alpha', 'color' => '#000000']);
        $this->assertSame([1, 2], [$a->sort_order, $b->sort_order]);

        $x = Club::query()->create(['name' => 'Zeta-Verein', 'color' => '#000000']);
        $y = Club::query()->create(['name' => 'Alpha-Verein', 'color' => '#000000']);
        $this->assertSame([$x->id, $y->id], Club::query()->ordered()->pluck('id')->all());
    }

    public function test_admin_reorders_rooms_and_clubs_and_home_follows(): void
    {
        $saal = Room::query()->create(['name' => 'Saal', 'color' => '#000000']);
        $kueche = Room::query()->create(['name' => 'Küche', 'color' => '#000000']);
        $club = Room::query()->create(['name' => 'Clubraum', 'color' => '#000000']);
        $s = Club::query()->create(['name' => 'Schützen', 'color' => '#000000']);
        $m = Club::query()->create(['name' => 'Musiker', 'color' => '#000000']);

        $this->actingAs($this->admin)->put(route('admin.rooms.reorder'), ['ids' => [$club->id, $saal->id, $kueche->id]])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->put(route('admin.clubs.reorder'), ['ids' => [$m->id, $s->id]])->assertSessionHasNoErrors();

        auth()->logout();
        $this->get('/')->assertInertia(fn ($p) => $p
            ->where('rooms.0.name', 'Clubraum')
            ->where('rooms.1.name', 'Saal')
            ->where('rooms.2.name', 'Küche')
            ->where('clubs.0.name', 'Musiker')
            ->where('clubs.1.name', 'Schützen'));

        $this->actingAs($this->admin)->get(route('admin.pages.index'))
            ->assertInertia(fn ($p) => $p->where('groups.1.pages.0.title', 'Clubraum')->where('groups.2.pages.0.title', 'Musiker'));
    }

    public function test_reorder_validation_and_permissions(): void
    {
        $room = Room::query()->create(['name' => 'Saal', 'color' => '#000000']);

        $this->actingAs($this->admin)->put(route('admin.rooms.reorder'), ['ids' => [$room->id, 999]])->assertSessionHasErrors('ids.1');

        $member = User::factory()->create();
        $this->actingAs($member)->put(route('admin.rooms.reorder'), ['ids' => [$room->id]])->assertForbidden();
        $this->actingAs($member)->put(route('admin.clubs.reorder'), ['ids' => []])->assertForbidden();
    }
}
