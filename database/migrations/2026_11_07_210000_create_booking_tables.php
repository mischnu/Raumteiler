<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 30);
            $table->string('provider_id');
            $table->string('email')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'provider_id']);
            $table->unique(['user_id', 'provider']);
        });

        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->string('name');
            $table->string('role', 20)->default('member');
            $table->string('token_hash', 64)->unique();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
            $table->index('email');
        });

        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->string('color', 7)->default('#3b82f6');
            $table->decimal('price_per_hour', 8, 2)->nullable();
            $table->decimal('price_per_day', 8, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('booking_requests', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('phone', 50)->nullable();
            $table->string('organization')->nullable();
            $table->string('purpose');
            $table->unsignedInteger('attendees')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->boolean('is_whole_house')->default(false);
            $table->text('message')->nullable();
            $table->decimal('price_estimate', 10, 2)->nullable();
            $table->string('status', 20)->default('new'); // new, accepted, declined
            $table->text('response_message')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamp('privacy_accepted_at');
            $table->timestamp('anonymized_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'starts_at']);
        });

        Schema::create('booking_request_room', function (Blueprint $table) {
            $table->foreignId('booking_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->primary(['booking_request_id', 'room_id']);
        });

        Schema::create('booking_series', function (Blueprint $table) {
            $table->id();
            $table->string('frequency', 10); // daily, weekly, monthly
            $table->unsignedSmallInteger('interval')->default(1);
            $table->json('weekdays')->nullable(); // ISO 1..7 for weekly
            $table->string('monthly_mode', 20)->nullable(); // day_of_month, nth_weekday
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->unsignedSmallInteger('occurrences')->nullable();
            $table->time('start_time');
            $table->time('end_time');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('series_id')->nullable()->constrained('booking_series')->cascadeOnDelete();
            $table->foreignId('booking_request_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->boolean('is_title_public')->default(false);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->boolean('is_whole_house')->default(false);
            $table->string('status', 20)->default('pending'); // pending, confirmed, rejected, cancelled
            $table->string('contact_name')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 50)->nullable();
            $table->unsignedInteger('attendees')->nullable();
            $table->decimal('price', 10, 2)->nullable();
            $table->text('internal_note')->nullable();
            $table->text('status_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->index(['starts_at', 'ends_at']);
            $table->index('status');
        });

        Schema::create('booking_room', function (Blueprint $table) {
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->primary(['booking_id', 'room_id']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 60);
            $table->nullableMorphs('subject');
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        foreach (['activity_logs', 'settings', 'booking_room', 'bookings', 'booking_series', 'booking_request_room', 'booking_requests', 'rooms', 'invitations', 'social_accounts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
