<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('security_email_fingerprint', 64)->nullable();
        });
        Schema::table('peristiwa_keselamatan', function (Blueprint $table) {
            $table->timestampTz('alert_planned_at')->nullable();
            $table->string('alert_plan_status', 20)->nullable();
        });
        Schema::create('security_alert_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('peristiwa_keselamatan')->restrictOnDelete();
            $table->unsignedBigInteger('recipient_id');
            $table->string('recipient_fingerprint', 64);
            $table->string('status', 20)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('next_attempt_at')->nullable();
            $table->timestampTz('attempted_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->string('failure_code', 40)->nullable();
            $table->timestampsTz();
            $table->unique(['event_id', 'recipient_id']);
            $table->index(['status', 'next_attempt_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_alert_deliveries');
        Schema::table('peristiwa_keselamatan', fn (Blueprint $table) => $table->dropColumn(['alert_planned_at', 'alert_plan_status']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('security_email_fingerprint'));
    }
};
