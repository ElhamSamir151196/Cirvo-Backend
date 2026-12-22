<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Moved ahead by each sign of life from the world server; past or null = the guest isn't in the room.
        Schema::table('guest_sessions', fn (Blueprint $table) => $table->timestamp('present_until')->nullable());
    }

    public function down(): void
    {
        Schema::table('guest_sessions', fn (Blueprint $table) => $table->dropColumn('present_until'));
    }
};
