<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('billing_sslcommerz_payments', function (Blueprint $table): void {
            // Dev-only test payments (Module 8). Real gateway payments stay
            // false. Set only by a test-mode checkout / test-pay.
            $table->boolean('is_test')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('billing_sslcommerz_payments', function (Blueprint $table): void {
            $table->dropColumn('is_test');
        });
    }
};
