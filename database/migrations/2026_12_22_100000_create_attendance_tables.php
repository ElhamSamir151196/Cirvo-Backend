<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Raw presence signals (SRS "attendance_events"). Times are the SERVER's clock (UTC); the client's own
        // time is kept only for diagnostics. One row per signal; `client_event_id` makes retries idempotent.
        Schema::create('attendance_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            // One browser tab / device / world-server connection.
            $table->string('connection_id', 64);
            $table->string('type', 30);
            $table->string('source', 20);
            $table->timestamp('occurred_at', 3);
            $table->timestamp('client_time', 3)->nullable();
            $table->uuid('client_event_id')->nullable();
            $table->jsonb('metadata')->nullable();
            $table->timestamp('created_at', 3)->nullable();

            $table->index(['organization_id', 'user_id', 'occurred_at']);
            $table->unique(['user_id', 'client_event_id']);
        });

        // The calculated attendance of one member at one scheduled session (SRS "attendance_sessions").
        // Recalculated from events until finalized; `overrides` holds audited manual corrections.
        Schema::create('attendance_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('scheduled_session_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('first_join_at')->nullable();
            $table->timestamp('last_leave_at')->nullable();
            $table->unsignedInteger('raw_lateness_seconds')->default(0);
            $table->unsignedInteger('counted_lateness_seconds')->default(0);
            $table->unsignedInteger('connected_seconds')->default(0);
            $table->unsignedInteger('break_seconds')->default(0);
            $table->unsignedInteger('idle_seconds')->default(0);
            $table->unsignedSmallInteger('disconnects')->default(0);
            $table->string('status', 20);
            // Why a record needs a human look (repeated_disconnects, correction_requested).
            $table->string('review_reason', 40)->nullable();
            $table->jsonb('overrides')->nullable();
            $table->timestamp('calculated_at')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();

            $table->unique(['scheduled_session_id', 'user_id']);
            $table->index(['organization_id', 'user_id']);
        });

        // Every manual correction, with its reason (SRS §5.3, §13.1).
        Schema::create('attendance_adjustments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('attendance_record_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 500);
            $table->jsonb('before');
            $table->jsonb('after');
            $table->timestamp('created_at')->nullable();
        });

        // A mentor asks an admin to correct a student's record ("Request edit").
        Schema::create('attendance_correction_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('attendance_record_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('requested_status', 20)->nullable();
            $table->string('reason', 500);
            $table->string('status', 20)->default('pending');
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();

            $table->index(['attendance_record_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_correction_requests');
        Schema::dropIfExists('attendance_adjustments');
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('attendance_events');
    }
};
