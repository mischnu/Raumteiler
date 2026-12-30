<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Media;
use App\Models\Page;
use App\Models\Room;
use App\Models\User;
use App\Support\PageRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('public');
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['role' => 'admin'])->save();
    }

    private function upload(int $w = 3000, int $h = 2000): Media
    {
        $this->actingAs($this->admin)
            ->post(route('admin.media.store'), ['files' => [UploadedFile::fake()->image('foto.jpg', $w, $h)]], ['Accept' => 'application/json'])
            ->assertCreated();

        return Media::query()->latest('id')->firstOrFail();
    }

    public function test_rooms_and_clubs_get_pages_automatically(): void
    {
        $room = Room::query()->create(['name' => 'Küche', 'color' => '#000000', 'description' => 'Mit Herd']);
        $club = Club::query()->create(['name' => 'Schützengesellschaft', 'short_name' => 'Schützen', 'color' => '#000000']);

        $this->assertSame('kueche', $room->page->slug);
        $this->assertSame('Mit Herd', $room->page->intro);
        $this->assertSame('schuetzen', $club->page->slug);

        $this->get('/raum/kueche')->assertOk()->assertInertia(fn ($p) => $p->component('public/RoomPage')->where('room.name', 'Küche'));
        $this->get('/verein/schuetzen')->assertOk()->assertInertia(fn ($p) => $p->component('public/ClubPage'));

        // Umbenennen übernimmt den Titel, solange er nicht angepasst wurde
        $room->update(['name' => 'Großküche']);
        $this->assertSame('Großküche', $room->fresh()->page->title);
    }

    public function test_upload_is_resized_and_stripped(): void
    {
        $media = $this->upload(4000, 3000);

        $this->assertSame(1920, $media->width);
        $this->assertSame(1440, $media->height);
        Storage::disk('public')->assertExists([$media->path, $media->thumb_path]);
        $this->assertStringEndsWith('.webp', $media->path);
        $thumb = getimagesizefromstring(Storage::disk('public')->get($media->thumb_path));
        $this->assertSame(640, $thumb[0]);
    }

    public function test_only_images_can_be_uploaded(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.media.store'), ['files' => [UploadedFile::fake()->create('virus.php', 10, 'text/x-php')]], ['Accept' => 'application/json'])
            ->assertUnprocessable();
        $this->assertSame(0, Media::query()->count());
    }

    public function test_admin_builds_home_page_with_blocks(): void
    {
        $a = $this->upload();
        $b = $this->upload();
        $home = Page::home();

        $this->actingAs($this->admin)->put(route('admin.pages.update', $home), [
            'title' => 'Willkommen im Vereinsheim',
            'intro' => 'Unser Heim für alle.',
            'cover_media_id' => $a->id,
            'blocks' => [
                ['type' => 'text', 'text' => "## Geschichte\nSeit **1950** <script>alert(1)</script> [Link](javascript:alert(1))"],
                ['type' => 'image', 'media_id' => $a->id, 'caption' => 'Außenansicht'],
                ['type' => 'gallery', 'media_ids' => [$a->id, $b->id]],
            ],
        ])->assertSessionHasNoErrors();

        $this->get('/')->assertOk()->assertInertia(fn ($p) => $p
            ->component('Welcome')
            ->where('page.title', 'Willkommen im Vereinsheim')
            ->where('page.cover.id', $a->id)
            ->has('page.blocks', 3)
            ->where('page.blocks.0.html', fn ($html) => str_contains($html, '<h2>Geschichte</h2>')
                && str_contains($html, '<strong>1950</strong>')
                && ! str_contains($html, '<script')
                && ! str_contains($html, 'javascript:'))
            ->where('page.blocks.1.caption', 'Außenansicht')
            ->has('page.blocks.2.images', 2));
    }

    public function test_gallery_keeps_chosen_image_order(): void
    {
        [$a, $b, $c] = [$this->upload(400, 300), $this->upload(400, 300), $this->upload(400, 300)];
        $home = Page::home();

        $this->actingAs($this->admin)->put(route('admin.pages.update', $home), [
            'title' => 'Start',
            'blocks' => [['type' => 'gallery', 'media_ids' => [$c->id, $a->id, $b->id]]],
        ])->assertSessionHasNoErrors();

        $this->assertSame([$c->id, $a->id, $b->id], $home->fresh()->blocks[0]['media_ids']);
        $this->get('/')->assertInertia(fn ($p) => $p
            ->where('page.blocks.0.images.0.id', $c->id)
            ->where('page.blocks.0.images.1.id', $a->id)
            ->where('page.blocks.0.images.2.id', $b->id));
    }

    public function test_external_links_open_in_new_tab(): void
    {
        config(['app.url' => 'https://raumteiler.example']);

        $html = PageRenderer::markdown('[Extern](https://example.org) [Intern](/raum/saal) [Eigene Domain](https://raumteiler.example/anfrage) [Mail](mailto:info@example.org)');

        $this->assertStringContainsString('<a rel="noopener noreferrer" target="_blank" href="https://example.org">Extern</a>', $html);
        $this->assertStringContainsString('<a href="/raum/saal">Intern</a>', $html);
        $this->assertStringContainsString('<a href="https://raumteiler.example/anfrage">Eigene Domain</a>', $html);
        $this->assertStringContainsString('<a href="mailto:info@example.org">Mail</a>', $html);
        $this->assertSame(1, substr_count($html, 'target="_blank"'));
    }

    public function test_block_validation(): void
    {
        $this->actingAs($this->admin)->put(route('admin.pages.update', Page::home()), [
            'title' => 'X',
            'blocks' => [['type' => 'image', 'media_id' => null], ['type' => 'video']],
        ])->assertSessionHasErrors(['blocks.0.media_id', 'blocks.1.type']);

        $this->actingAs($this->admin)->put(route('admin.pages.update', Page::home()), [
            'title' => 'X',
            'blocks' => [['type' => 'gallery', 'media_ids' => [999]]],
        ])->assertSessionHasErrors('blocks.0.media_ids.0');
    }

    public function test_custom_pages_drafts_menu_and_delete(): void
    {
        $this->actingAs($this->admin)->post(route('admin.pages.store'), ['title' => 'Anfahrt & Parken'])->assertRedirect();
        $page = Page::query()->where('type', 'custom')->sole();
        $this->assertSame('anfahrt-parken', $page->slug);
        $this->assertFalse($page->is_published);

        // Entwurf: Gäste sehen nichts, Admins schon
        auth()->logout();
        $this->get('/seite/anfahrt-parken')->assertNotFound();
        $this->actingAs($this->admin)->get('/seite/anfahrt-parken')->assertOk();

        $this->actingAs($this->admin)->put(route('admin.pages.update', $page), [
            'title' => 'Anfahrt', 'slug' => 'anfahrt', 'is_published' => true, 'show_in_menu' => true, 'blocks' => [],
        ])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/seite/anfahrt')->assertOk();
        $this->get('/')->assertInertia(fn ($p) => $p->where('menuPages.0.title', 'Anfahrt'));

        $this->actingAs($this->admin)->delete(route('admin.pages.destroy', $page))->assertRedirect();
        $this->assertNull($page->fresh());
        $this->actingAs($this->admin)->delete(route('admin.pages.destroy', Page::home()))->assertForbidden();
    }

    public function test_media_in_use_cannot_be_deleted(): void
    {
        $media = $this->upload();
        $this->actingAs($this->admin)->put(route('admin.pages.update', Page::home()), [
            'title' => 'Start', 'blocks' => [['type' => 'image', 'media_id' => $media->id]],
        ]);

        $this->actingAs($this->admin)->deleteJson(route('admin.media.destroy', $media))->assertUnprocessable();

        $this->actingAs($this->admin)->put(route('admin.pages.update', Page::home()), ['title' => 'Start', 'blocks' => []]);
        $this->actingAs($this->admin)->deleteJson(route('admin.media.destroy', $media))->assertOk();
        Storage::disk('public')->assertMissing($media->path);
    }

    public function test_only_admins_manage_pages(): void
    {
        $approver = User::factory()->create();
        $approver->forceFill(['role' => 'approver'])->save();

        $this->actingAs($approver)->get(route('admin.pages.index'))->assertForbidden();
        $this->actingAs($approver)->post(route('admin.media.store'), ['files' => [UploadedFile::fake()->image('a.jpg')]])->assertForbidden();
        $this->actingAs($approver)->put(route('admin.pages.update', Page::home()), ['title' => 'Hack', 'blocks' => []])->assertForbidden();
    }

    public function test_admin_pages_render(): void
    {
        $this->actingAs($this->admin)->get(route('admin.pages.index'))->assertOk()->assertInertia(fn ($p) => $p->component('admin/Pages'));
        $this->actingAs($this->admin)->get(route('admin.pages.edit', Page::home()))->assertOk()->assertInertia(fn ($p) => $p->component('admin/PageEdit'));
    }
}
