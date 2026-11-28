<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How the host last left "Add to library?" when answering a suggestion,
     * so the next suggestion's box starts the same way, across launches.
     * Ticked for everyone until they untick it, as it always started.
     */
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->boolean('add_to_library_default')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn('add_to_library_default');
        });
    }
};
