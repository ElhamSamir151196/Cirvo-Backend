<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Channels and direct messages (SRS FR-VO-08). A channel's readers come from its audience and team;
        // a direct conversation has exactly two participants.
        Schema::create('conversations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('name', 80)->nullable();
            $table->string('slug', 100);
            $table->string('description', 300)->nullable();
            // Channels only: everyone | mentors | students, optionally limited to one team.
            $table->string('audience', 20)->nullable();
            $table->foreignUuid('team_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_default')->default(false);
            // Direct only: the two user ids, sorted, so a pair never gets two conversations.
            $table->string('direct_key', 80)->nullable();
            // Sequence of the latest message; every message takes the next number (ordering and unread counts).
            $table->unsignedBigInteger('last_seq')->default(0);
            $table->timestamp('last_message_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'slug']);
            $table->unique(['organization_id', 'direct_key']);
            $table->index(['organization_id', 'kind']);
        });

        // Read state per member (and the two members of a direct conversation).
        Schema::create('conversation_participants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('last_read_seq')->default(0);
            $table->timestamps();

            $table->unique(['conversation_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('conversation_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('seq');
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body')->nullable();
            // Set by the client so a retried send is not stored twice.
            $table->string('client_id', 64)->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->foreignUuid('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();

            $table->unique(['conversation_id', 'seq']);
            $table->unique(['user_id', 'client_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversation_participants');
        Schema::dropIfExists('conversations');
    }
};
