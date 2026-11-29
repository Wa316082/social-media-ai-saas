<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('platform_staff', function (Blueprint $table) {
            // NULL preserves existing staff role presets; [] grants nothing.
            $table->json('permissions')->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('platform_staff', fn (Blueprint $table) => $table->dropColumn('permissions'));
    }
};
