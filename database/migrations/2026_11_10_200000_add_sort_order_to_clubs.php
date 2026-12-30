<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Reihenfolge der Vereine (per Drag & Drop in der Verwaltung). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            $table->unsignedInteger('sort_order')->default(0)->after('color');
        });

        // Bisherige Reihenfolge (alphabetisch) übernehmen
        foreach (DB::table('clubs')->orderBy('name')->pluck('id') as $i => $id) {
            DB::table('clubs')->where('id', $id)->update(['sort_order' => $i + 1]);
        }
        // Räume ebenfalls lückenlos durchnummerieren
        foreach (DB::table('rooms')->orderBy('sort_order')->orderBy('name')->pluck('id') as $i => $id) {
            DB::table('rooms')->where('id', $id)->update(['sort_order' => $i + 1]);
        }
    }

    public function down(): void
    {
        Schema::table('clubs', fn (Blueprint $t) => $t->dropColumn('sort_order'));
    }
};
