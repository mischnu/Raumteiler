<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Öffentliche Seiten aus Bausteinen (Text, Bild, Galerie) und eine Mediathek.
 * Startseite, je Raum und je Verein eine Seite werden automatisch angelegt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->string('path');
            $table->string('thumb_path');
            $table->string('original_name');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedInteger('size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10); // home, room, club, custom
            $table->foreignId('room_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('club_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->string('slug', 120);
            $table->string('title');
            $table->text('intro')->nullable();
            $table->json('blocks')->nullable();
            $table->foreignId('cover_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->boolean('is_published')->default(true);
            $table->boolean('show_in_menu')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['type', 'slug']);
        });

        // Startseite (übernimmt den bisherigen Begrüßungstext) und Seiten für bestehende Räume/Vereine
        $welcome = DB::table('settings')->where('key', 'welcome_text')->value('value');
        $now = now();
        DB::table('pages')->insert([
            'type' => 'home', 'slug' => 'start', 'title' => 'Willkommen',
            'intro' => $welcome ?: 'Hier siehst du, wann unser Vereinsheim frei ist, und kannst direkt eine Buchungsanfrage stellen.',
            'blocks' => '[]', 'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach (DB::table('rooms')->get() as $room) {
            DB::table('pages')->insert([
                'type' => 'room', 'room_id' => $room->id, 'slug' => $this->slug('room', $room->name), 'title' => $room->name,
                'intro' => $room->description, 'blocks' => '[]', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        foreach (DB::table('clubs')->get() as $club) {
            DB::table('pages')->insert([
                'type' => 'club', 'club_id' => $club->id, 'slug' => $this->slug('club', $club->short_name ?: $club->name), 'title' => $club->name,
                'blocks' => '[]', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    private function slug(string $type, string $name): string
    {
        $base = Str::slug($name, '-', 'de') ?: $type;
        $slug = $base;
        for ($i = 2; DB::table('pages')->where('type', $type)->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    public function down(): void
    {
        Schema::dropIfExists('pages');
        Schema::dropIfExists('media');
    }
};
