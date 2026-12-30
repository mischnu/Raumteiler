<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Seit Gast-Anfragen direkt als externe Buchung in den Freigaben landen, bestimmt
 * der Status der Buchung (inkl. approved_by/approved_at) den Stand der Anfrage.
 * Die eigenen Statusfelder der Anfrage waren nur noch eine doppelte Buchführung.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_requests', function (Blueprint $table) {
            $table->dropIndex(['status', 'starts_at']);
        });
        Schema::table('booking_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('handled_by');
            $table->dropColumn(['status', 'handled_at']);
            $table->index('starts_at');
        });
    }

    public function down(): void
    {
        Schema::table('booking_requests', function (Blueprint $table) {
            $table->dropIndex(['starts_at']);
            $table->string('status', 20)->default('new')->after('price_estimate');
            $table->foreignId('handled_by')->nullable()->after('response_message')->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable()->after('handled_by');
            $table->index(['status', 'starts_at']);
        });
    }
};
