<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sms_reminders', function (Blueprint $table) {
            $table->string('provider', 20)->default('legacy');
            $table->string('provider_device_id', 24)->nullable();
            $table->dateTime('delivered_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sms_reminders', fn (Blueprint $table) => $table->dropColumn(['provider', 'provider_device_id', 'delivered_at']));
    }
};
