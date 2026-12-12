<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_audit_events', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('module', 20);
            $table->string('booking_reference', 64);
            $table->string('event', 80);
            $table->string('actor_type', 20)->default('system');
            $table->string('actor_id', 64)->nullable();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32)->nullable();
            $table->string('summary', 255);
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['module', 'booking_reference', 'created_at'], 'booking_audit_booking_timeline_idx');
            $table->index(['event', 'created_at'], 'booking_audit_event_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_audit_events');
    }
};
