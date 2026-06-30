<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-device activity log: one row per discrete thing the cloud did for a device
 * — an ingest (match/miss + recognition latency) or a metadata vendor step
 * (iTunes duration/tracklist, lyrics: ok/fail + latency + source). Backs the
 * board detail view's timeline + the match-rate / vendor-latency aggregates.
 * Bounded by a per-device cap (DeviceEvent::CAP), trimmed on write.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->index();
            $table->string('type')->index();        // ingest.match | ingest.miss | meta.duration | meta.tracklist | meta.lyrics
            $table->boolean('ok')->nullable();       // match / vendor-hit outcome
            $table->unsignedInteger('latency_ms')->nullable();
            $table->string('track_id')->nullable();
            $table->string('title')->nullable();
            $table->string('artist')->nullable();
            $table->json('detail')->nullable();      // {source, error, album, offset, miss_count, ...}
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_events');
    }
};
