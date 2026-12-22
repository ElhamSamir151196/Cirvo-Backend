<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The Google account an organization stores its recordings in (one per organization).
        Schema::create('drive_connections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('email', 255);
            // Encrypted by the model.
            $table->text('refresh_token');
            $table->text('access_token')->nullable();
            $table->timestamp('access_token_expires_at')->nullable();
            $table->string('folder_name', 120);
            $table->string('folder_id', 128)->nullable();
            // connected | expired | error
            $table->string('status', 20);
            $table->foreignUuid('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Room recordings. The file goes from the host's browser to Drive; only facts about it are kept here.
        Schema::create('recordings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('room_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('scheduled_session_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('host_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 160);
            $table->string('mime_type', 100);
            // recording | pending | uploading | retrying | uploaded | failed
            $table->string('status', 20);
            $table->string('error', 40)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->unsignedBigInteger('uploaded_bytes')->default(0);
            // Encrypted by the model: whoever has the URL can send the file.
            $table->text('upload_url')->nullable();
            $table->string('drive_file_id', 128)->nullable();
            $table->string('drive_url', 500)->nullable();
            // Last time the host's browser reported anything.
            $table->timestamp('last_activity_at');
            $table->timestamps();

            $table->index(['organization_id', 'started_at']);
        });

        // Members who were in the room: they may see the recording in their list.
        Schema::create('recording_participants', function (Blueprint $table) {
            $table->foreignUuid('recording_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['recording_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recording_participants');
        Schema::dropIfExists('recordings');
        Schema::dropIfExists('drive_connections');
    }
};
