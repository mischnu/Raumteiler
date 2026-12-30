<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Der Begrüßungstext wurde mit den bearbeitbaren Seiten in die Startseite
 * übernommen (Einleitung der Seite „home“) und wird nicht mehr verwendet.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->where('key', 'welcome_text')->delete();
        Cache::forget('settings');
    }

    public function down(): void
    {
        // Der Text lebt in der Startseite weiter; nichts wiederherzustellen.
    }
};
