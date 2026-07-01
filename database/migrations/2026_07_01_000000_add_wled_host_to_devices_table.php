<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The board's WLED LAN host (e.g. "192.168.1.117"), so the preset-manager page knows where
// to talk to. Browser prepends http://. Nullable: a board without one just shows the host form.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->string('wled_host')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn('wled_host');
        });
    }
};
