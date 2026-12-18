<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Controlled access links (SRS §4.3–4.4): private workspace, public guest, passwordless.
        // Member invitations live in the `invitations` table (Phase 2).
        Schema::create('access_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('name', 120);
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('room_id')->nullable()->constrained()->nullOnDelete();
            // Private links: the code is not a secret (sign-in is still required) and is stored as is.
            // Guest / passwordless links: the code is a secret; only its hash + a short prefix are stored.
            $table->string('code', 64)->nullable()->unique();
            $table->string('token_hash', 64)->nullable()->unique();
            $table->string('token_prefix', 8)->nullable();
            // Passwordless: the only person who can use it.
            $table->foreignUuid('target_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('uses_count')->default(0);
            $table->boolean('requires_approval')->default(false);
            // {microphone, camera, screen_share, chat} granted to guests.
            $table->jsonb('permissions')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignUuid('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'type']);
        });

        // A guest identity created from a public guest link. Never a User: guests can't
        // carry the identity or privileges of a student or mentor (SRS §4.4).
        Schema::create('guest_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('access_link_id')->constrained()->cascadeOnDelete();
            $table->string('display_name', 80);
            $table->string('token_hash', 64)->unique();
            // pending (waiting for host approval) | approved | denied
            $table->string('status', 20);
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('expires_at');
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'created_at']);
            $table->index(['access_link_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_sessions');
        Schema::dropIfExists('access_links');
    }
};
