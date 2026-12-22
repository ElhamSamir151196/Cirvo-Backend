<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The link token, encrypted with APP_KEY, so an admin can copy a pending invitation's link.
        // Null for invitations sent before this column existed, and once accepted or revoked.
        Schema::table('invitations', function (Blueprint $table) {
            $table->text('link_token')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invitations', function (Blueprint $table) {
            $table->dropColumn('link_token');
        });
    }
};
