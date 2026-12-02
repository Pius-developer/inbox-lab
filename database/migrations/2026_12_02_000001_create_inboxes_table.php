<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inboxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            // The API key is shown again in the app, so it is stored encrypted; lookups use the SHA-256 hash.
            $table->string('token_hash', 64)->unique();
            $table->text('token');
            $table->unsignedSmallInteger('retention_days')->default(7);
            $table->unsignedInteger('max_messages')->default(500);
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inbox_id')->constrained()->cascadeOnDelete();
            $table->string('source', 10)->default('api'); // api, raw, sample
            $table->string('message_id')->nullable();
            $table->string('from_email')->nullable();
            $table->string('from_name')->nullable();
            $table->json('to');
            $table->json('cc')->nullable();
            $table->json('bcc')->nullable();
            $table->string('reply_to')->nullable();
            $table->string('subject')->default('');
            $table->longText('html')->nullable();
            $table->longText('text')->nullable();
            $table->json('headers');
            $table->longText('raw');
            $table->unsignedInteger('size')->default(0);
            $table->decimal('spam_score', 4, 1)->nullable();
            $table->json('report')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['inbox_id', 'created_at']);
        });

        Schema::create('message_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->string('filename');
            $table->string('content_type')->default('application/octet-stream');
            $table->string('content_id')->nullable();
            $table->boolean('inline')->default(false);
            $table->unsignedInteger('size')->default(0);
            $table->string('path');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_attachments');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('inboxes');
    }
};
