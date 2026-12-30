<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Geheimer Schlüssel für den Kalender-Feed (iCal) eines Vereins.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            $table->string('feed_token', 64)->nullable()->unique()->after('sort_order');
        });

        foreach (DB::table('clubs')->pluck('id') as $id) {
            DB::table('clubs')->where('id', $id)->update(['feed_token' => Str::random(40)]);
        }
    }

    public function down(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            $table->dropUnique(['feed_token']);
            $table->dropColumn('feed_token');
        });
    }
};
