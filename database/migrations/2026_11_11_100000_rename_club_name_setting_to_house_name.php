<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Die Einstellung für den Namen des Vereinsheims hieß historisch „club_name“,
 * obwohl sie das Haus und keinen Verein beschreibt.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->renameKey('club_name', 'house_name');
    }

    public function down(): void
    {
        $this->renameKey('house_name', 'club_name');
    }

    private function renameKey(string $from, string $to): void
    {
        if (! DB::table('settings')->where('key', $to)->exists()) {
            DB::table('settings')->where('key', $from)->update(['key' => $to]);
        }
        DB::table('settings')->where('key', $from)->delete();
        Cache::forget('settings');
    }
};
