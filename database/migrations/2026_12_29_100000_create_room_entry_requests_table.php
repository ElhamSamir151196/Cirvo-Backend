<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A member asks to enter a private room they aren't on the list of; an admin answers.
        Schema::create('room_entry_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('room_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            // pending | approved | denied
            $table->string('status', 20);
            // The asking app checks for an answer every few seconds; one that went quiet has given up.
            $table->timestamp('last_seen_at');
            // Approved: entry ends then. Moved ahead while the member stays in the office.
            $table->timestamp('granted_until')->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status', 'last_seen_at']);
            $table->index(['user_id', 'granted_until']);
        });

        // The same for guests waiting at a guest link.
        Schema::table('guest_sessions', fn (Blueprint $table) => $table->timestamp('last_seen_at')->nullable());

        // The password was chosen by an admin: the member must replace it before using the app.
        Schema::table('users', fn (Blueprint $table) => $table->boolean('must_change_password')->default(false));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('must_change_password'));
        Schema::table('guest_sessions', fn (Blueprint $table) => $table->dropColumn('last_seen_at'));
        Schema::dropIfExists('room_entry_requests');
    }
};
