<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marks records created by "Load demo data" in the admin settings, so that deleting
 * the demo data never touches real records.
 */
return new class extends Migration
{
    private const TABLES = ['clubs', 'rooms', 'booking_series', 'booking_requests', 'bookings'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->boolean('is_demo')->default(false)->index());
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['is_demo']);
                $table->dropColumn('is_demo');
            });
        }
    }
};
