<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A navigable 2D office of an organization. map_config holds the Tiled JSON map (Phase 8 renders it).
        Schema::create('workspaces', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('slug', 120);
            $table->string('description', 500)->nullable();
            $table->jsonb('map_config')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(['organization_id', 'slug']);
        });

        // An area of a workspace with its own access rules (SRS FR-VO-03, data model "rooms").
        Schema::create('rooms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('slug', 100);
            // lobby | open | meeting | focus | guest
            $table->string('type', 20)->default('open');
            $table->string('color', 20)->default('blue');
            $table->boolean('is_private')->default(false);
            $table->boolean('allow_guests')->default(false);
            // {microphone, camera, screen_share, recording}
            $table->jsonb('features');
            $table->unsignedSmallInteger('capacity')->nullable();
            // Tile rectangle on the map {x, y, width, height}; drawn on the map after creating.
            $table->jsonb('area')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['workspace_id', 'slug']);
            $table->index(['organization_id', 'workspace_id']);
        });

        // Who may enter a private ("invite only") room. Admins can always enter.
        Schema::create('room_members', function (Blueprint $table) {
            $table->foreignUuid('room_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['room_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_members');
        Schema::dropIfExists('rooms');
        Schema::dropIfExists('workspaces');
    }
};
