<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Angepasste Mail-Vorlagen. Standardtexte stehen im Code (App\Mail\MailTemplates);
 * hier werden nur Änderungen durch Admins gespeichert.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_templates', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->string('subject');
            $table->text('body');
            $table->string('button_text', 100)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_templates');
    }
};
