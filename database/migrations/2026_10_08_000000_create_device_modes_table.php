<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The library modes a device has reported (PUT /api/library, Board 1's library.json),
 * plus the operator's curation per row: `enabled` (offered in the Builder) and `label`
 * (overrides the library name). GET /api/catalog is the enabled subset. See docs/builder.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_modes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id');
            $table->string('segment');                 // panel | strip
            $table->unsignedTinyInteger('slot');       // Board 1 preset slot (panel 1–119, strip 120–169)
            $table->string('name');                    // library name (`n`)
            $table->boolean('audio');                  // audio-reactive bucket
            $table->boolean('enabled')->default(true);
            $table->string('label')->nullable();       // operator override for `n`
            $table->timestamps();
            $table->unique(['device_id', 'segment', 'slot']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_modes');
    }
};
