<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sms_reminder_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscriber_id')->unique()->constrained()->restrictOnDelete();
            $table->boolean('enabled')->default(false);
            $table->text('phone');
            $table->text('consent_note')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('sms_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('reminder_date');
            $table->date('billing_month');
            $table->date('due_date');
            $table->unsignedBigInteger('amount_centavos');
            $table->string('source', 16);
            $table->text('phone');
            $table->text('message');
            $table->uuid('request_key')->unique();
            $table->string('provider_id')->nullable()->unique();
            $table->string('status', 20)->default('creating')->index();
            $table->string('failure_kind', 24)->nullable();
            $table->string('error')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['subscription_id', 'reminder_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_reminders');
        Schema::dropIfExists('sms_reminder_preferences');
    }
};
