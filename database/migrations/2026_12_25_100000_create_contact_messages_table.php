<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Messages from the public Contact page. Platform level (no organization_id).
        Schema::create('contact_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->string('organization', 150)->nullable();
            $table->string('email', 190);
            $table->string('phone', 20)->nullable();
            $table->string('team_size', 10);
            $table->text('message');
            $table->string('locale', 5);
            $table->ipAddress('ip')->nullable();
            $table->string('status', 10)->default('new');
            $table->foreignUuid('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_messages');
    }
};
