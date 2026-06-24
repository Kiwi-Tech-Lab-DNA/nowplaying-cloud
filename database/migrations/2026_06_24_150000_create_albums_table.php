<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fleet-wide album tracklist cache (design §6). Keyed by Apple
     * `collection_id` so one fetch serves every device that taps a cover off that
     * album. `payload` is the parsed (oracle-shaped) tracklist; `title`/`artist`/
     * `cover_source_url` are denormalized for the `/album` response header.
     */
    public function up(): void
    {
        Schema::create('albums', function (Blueprint $table) {
            $table->string('collection_id')->primary();
            $table->string('title')->nullable();
            $table->string('artist')->nullable();
            $table->text('cover_source_url')->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('fetched_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('albums');
    }
};
