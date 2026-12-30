<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mehrere Vereine im Vereinsheim: Vereine, Vereinszugehörigkeit von Benutzern
 * und Räumen sowie Genehmigungen je Verein.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clubs', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('short_name', 30)->nullable();
            $table->string('color', 7)->default('#4f46e5');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('club_id')->nullable()->after('role')->constrained()->nullOnDelete();
        });

        Schema::table('invitations', function (Blueprint $table) {
            $table->foreignId('club_id')->nullable()->after('role')->constrained()->cascadeOnDelete();
        });

        // club_id = NULL bedeutet „gemeinsam genutzt“
        Schema::table('rooms', function (Blueprint $table) {
            $table->foreignId('club_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });

        Schema::create('booking_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['booking_id', 'club_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_approvals');
        Schema::table('rooms', fn (Blueprint $t) => $t->dropConstrainedForeignId('club_id'));
        Schema::table('invitations', fn (Blueprint $t) => $t->dropConstrainedForeignId('club_id'));
        Schema::table('users', fn (Blueprint $t) => $t->dropConstrainedForeignId('club_id'));
        Schema::dropIfExists('clubs');
    }
};
