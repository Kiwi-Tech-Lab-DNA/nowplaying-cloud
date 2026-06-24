<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The per-device `np_idle` ring backing the idle mosaic (design §6). One row
     * per album-key; newest-first by `last_heard_at` (move-to-top on a return).
     * `title`/`album`/`cover_source_url` stay first-seen so persisted covers
     * don't churn; `heard` accumulates every distinct track off the tile.
     */
    public function up(): void
    {
        Schema::create('recent_plays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->string('album_key');
            $table->string('title')->nullable();
            $table->string('artist')->nullable();
            $table->string('album')->nullable();
            $table->string('apple_id')->nullable();
            $table->text('cover_source_url')->nullable();
            $table->json('heard')->default('[]');
            $table->timestamp('last_heard_at');
            $table->timestamps();

            $table->unique(['device_id', 'album_key']);
            $table->index(['device_id', 'last_heard_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('recent_plays');
    }
};
