<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    /**
     * Per-device now-playing state (design doc §4/§6). `state` itself is never
     * stored — it is derived on read from these signals in a later slice.
     */
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->json('current_track')->nullable();
            $table->timestamp('last_ingest_at')->nullable();
            $table->unsignedInteger('miss_count')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn(['current_track', 'last_ingest_at', 'miss_count']);
        });
    }
};
