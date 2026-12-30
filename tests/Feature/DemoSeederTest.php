<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Support\Approvals;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_is_consistent(): void
    {
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);

        // Alle Rollen vorhanden
        $this->assertEqualsCanonicalizing(['admin', 'approver', 'member'], User::query()->distinct()->pluck('role')->all());

        // Keine Doppelbelegungen unter den aktiven Buchungen
        $availability = app(AvailabilityService::class);
        Booking::query()->blocking()->with('rooms')->get()->each(function (Booking $b) use ($availability) {
            $conflicts = $availability->conflicts($b->starts_at, $b->ends_at, $b->rooms->pluck('id')->all(), $b->is_whole_house, [$b->id]);
            $this->assertTrue($conflicts->isEmpty(), "Überschneidung bei {$b->title} am {$b->starts_at}");
        });

        // Serien, offene und teilweise freigegebene Buchungen
        $this->assertGreaterThan(0, Booking::query()->whereNotNull('series_id')->count());
        $this->assertGreaterThan(0, Booking::query()->where('status', 'pending')->count());
        $this->assertTrue(
            Booking::query()->where('status', 'pending')->with(['rooms', 'approvals'])->get()
                ->contains(fn (Booking $b) => $b->approvals->isNotEmpty() && $b->missingClubIds() !== []),
            'Es fehlt eine teilweise freigegebene Buchung',
        );

        // Beide Genehmiger sehen Arbeit
        $georg = User::query()->where('email', 'gs@raumteiler.test')->sole();
        $gerda = User::query()->where('email', 'gm@raumteiler.test')->sole();
        $this->assertGreaterThan(0, Approvals::pendingFor($georg)->count());
        $this->assertGreaterThan(0, Approvals::pendingFor($gerda)->count());

        // Gast-Anfragen: Ellen Extern ist bestätigt, eine weitere wartet
        $this->assertSame('confirmed', Booking::query()->where('contact_email', 'elex@example.com')->sole()->status);
        $this->assertGreaterThan(0, Booking::query()->externalPending()->count());

        // Öffentliche und nicht öffentliche Titel
        $this->assertTrue(Booking::query()->where('title', 'Übungsschießen')->get()->every->is_title_public);
        $this->assertFalse(Booking::query()->where('title', 'Generalversammlung Schützen')->sole()->is_title_public);

        // Seiten mit Inhalt und Bildern
        $this->assertNotNull(Page::home()->cover_media_id);
        $this->assertSame(3, Page::query()->where('type', 'room')->count());
        $this->assertGreaterThanOrEqual(5, Media::query()->count());

        // Demo-Login funktioniert
        $this->post('/login', ['email' => 'gs@raumteiler.test', 'password' => 'password'])->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_production_requires_own_demo_password(): void
    {
        Storage::fake('public');
        $this->app['env'] = 'production';
        config(['app.demo_password' => null]);

        try {
            $this->app->make(DatabaseSeeder::class)->run(); // direkt, ohne Rückfrage von db:seed im Produktivbetrieb
            $this->fail('Seeder hätte abbrechen müssen');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('DEMO_PASSWORD', $e->getMessage());
        } finally {
            $this->app['env'] = 'testing';
        }
        $this->assertSame(0, User::query()->count(), 'Es darf nichts angelegt worden sein');
    }

    public function test_demo_accounts_use_configured_password(): void
    {
        Storage::fake('public');
        config(['app.demo_password' => 'geheim-und-lang-42']);
        $this->seed(DatabaseSeeder::class);

        $this->post('/login', ['email' => 'as@raumteiler.test', 'password' => 'password'])->assertSessionHasErrors();
        $this->post('/login', ['email' => 'as@raumteiler.test', 'password' => 'geheim-und-lang-42'])->assertRedirect(route('dashboard', absolute: false));
    }
}
