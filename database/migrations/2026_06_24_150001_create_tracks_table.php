<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fleet-wide per-track metadata cache (design §6). Keyed by the stable
     * track id (Apple `apple_id`, else the synthetic `syn_…` key) — the same
     * `track_id` `/nowplaying` and `/lyrics` carry. The metadata worker writes
     * `duration_s` and the raw `lyrics` string here; both reads source from it
     * (no `duration_s`/`lyrics_available` columns on `devices`). A missing row
     * means the worker is still in flight (`/lyrics` reports `pending`).
     */
    public function up(): void
    {
        Schema::create('tracks', function (Blueprint $table) {
            $table->string('apple_id')->primary();
            $table->unsignedInteger('duration_s')->nullable();
            $table->text('lyrics')->nullable();
            $table->string('lyrics_source')->nullable(); // netease_yrc | lrclib | null
            $table->timestamp('fetched_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tracks');
    }
};
