<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cache the track → album `collectionId` mapping the metadata worker already
     * resolves, so `/album/{id}` taps read it from the DB instead of re-hitting
     * iTunes on every tap (the resolve is the one call AlbumLibrary couldn't skip).
     */
    public function up(): void
    {
        Schema::table('tracks', function (Blueprint $table) {
            $table->string('collection_id')->nullable()->after('apple_id');
        });
    }

    public function down(): void
    {
        Schema::table('tracks', function (Blueprint $table) {
            $table->dropColumn('collection_id');
        });
    }
};
