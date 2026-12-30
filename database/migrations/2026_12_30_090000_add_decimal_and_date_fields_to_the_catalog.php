<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->decimal('min_order_value', 10, 2)->default(0);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dateTime('sale_ends_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('sale_ends_at');
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('min_order_value');
        });
    }
};
