<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Separate from immutable financial/administrative audit evidence.
        // No prior events are inferred or backfilled.
        Schema::create('peristiwa_keselamatan', function (Blueprint $table) {
            $table->id();
            $table->string('group_key', 64)->unique();
            $table->string('event_type', 40);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->unsignedBigInteger('audit_id')->nullable()->index();
            $table->string('route_name', 100)->nullable();
            $table->unsignedInteger('occurrences')->default(1);
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at')->index();
            $table->timestampTz('alert_required_at')->nullable()->index();
            $table->string('alert_audience', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('peristiwa_keselamatan');
    }
};
