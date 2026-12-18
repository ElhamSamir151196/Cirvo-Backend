<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A schedule rule (SRS data model "schedule_rules"): who is expected, on which days, when, and the
        // attendance policy. Recurring weekly, or one-off (a single date — also used for extra sessions).
        Schema::create('schedules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->string('color', 20)->default('purple');
            $table->string('kind', 20)->default('recurring'); // recurring | one_off
            $table->foreignUuid('room_id')->nullable()->constrained()->nullOnDelete();
            $table->string('timezone', 64);
            // Weekdays as Carbon numbers: 0 = Sunday … 6 = Saturday (recurring only).
            $table->jsonb('days')->nullable();
            $table->time('start_time');
            $table->time('end_time');
            // First / last local date the rule applies to. A one-off has starts_on = ends_on.
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->unsignedSmallInteger('grace_minutes');
            $table->unsignedTinyInteger('minimum_attendance_percent');
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            // Deleting a schedule keeps it for the history of its past sessions.
            $table->softDeletes();

            $table->index(['organization_id', 'deleted_at']);
        });

        // Who a schedule is for: members and/or whole teams (resolved to members when sessions are generated).
        Schema::create('schedule_participants', function (Blueprint $table) {
            $table->foreignUuid('schedule_id')->constrained()->cascadeOnDelete();
            $table->string('participant_type', 10); // user | team
            $table->uuid('participant_id');

            $table->primary(['schedule_id', 'participant_type', 'participant_id']);
            $table->index(['participant_type', 'participant_id']);
        });

        // One occurrence of a schedule (SRS "scheduled_sessions"): UTC times and a snapshot of the policy
        // that applied, so later schedule edits never rewrite history.
        Schema::create('scheduled_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('schedule_id')->constrained()->cascadeOnDelete();
            $table->date('local_date');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('title', 120);
            $table->foreignUuid('room_id')->nullable()->constrained()->nullOnDelete();
            // {timezone, start_time, end_time, grace_minutes, minimum_attendance_percent, break_minutes}
            $table->jsonb('policy');
            $table->string('status', 20)->default('scheduled'); // scheduled | cancelled
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['schedule_id', 'local_date']);
            $table->index(['organization_id', 'starts_at']);
        });

        // Members expected at a session. `excused` is set by an approved absence / leave.
        Schema::create('scheduled_session_members', function (Blueprint $table) {
            $table->foreignUuid('scheduled_session_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('absence_id')->nullable();

            $table->primary(['scheduled_session_id', 'user_id']);
            $table->index('user_id');
        });

        // Days without sessions for the whole organization.
        Schema::create('holidays', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('name', 120);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'date']);
        });

        // Approved absences and leave of one member: their sessions in the range count as excused.
        Schema::create('absences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // leave | absence | sick
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('reason', 500)->nullable();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'user_id', 'starts_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('absences');
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('scheduled_session_members');
        Schema::dropIfExists('scheduled_sessions');
        Schema::dropIfExists('schedule_participants');
        Schema::dropIfExists('schedules');
    }
};
