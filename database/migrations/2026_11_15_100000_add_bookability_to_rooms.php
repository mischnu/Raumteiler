<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Wer einen Raum buchen darf: Gäste (öffentliche Anfrage) und Mitglieder anderer Vereine.
 * Standard: beides erlaubt – bestehende Räume ändern ihr Verhalten nicht.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->boolean('bookable_by_guests')->default(true)->after('is_active');
            $table->boolean('bookable_by_other_clubs')->default(true)->after('bookable_by_guests');
        });
    }

    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropColumn(['bookable_by_guests', 'bookable_by_other_clubs']);
        });
    }
};
