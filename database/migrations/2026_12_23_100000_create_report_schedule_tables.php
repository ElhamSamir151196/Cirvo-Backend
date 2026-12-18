<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "Email schedule": a summary of the previous day / week / month sent to recipients (SRS §6.3).
        Schema::create('report_schedules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('frequency', 20);
            $table->jsonb('recipients');
            // Optional report filters (team slug).
            $table->jsonb('filters')->nullable();
            $table->timestamp('next_run_at');
            $table->timestamp('last_sent_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('next_run_at');
        });

        // Delivery log: what was sent, to whom, and whether it worked.
        Schema::create('report_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('report_schedule_id')->nullable()->constrained()->nullOnDelete();
            $table->date('period_from');
            $table->date('period_to');
            $table->jsonb('recipients');
            $table->string('status', 20);
            $table->string('error', 500)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['organization_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_deliveries');
        Schema::dropIfExists('report_schedules');
    }
};
