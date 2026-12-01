<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('loyalty_settings')) {
            Schema::create('loyalty_settings', function (Blueprint $table) {
                $table->id();
                $table->integer('points_per_item')->default(1);
                $table->integer('rupiah_per_point')->default(1);
                $table->integer('min_redeem_points')->default(1);
                $table->boolean('is_points_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('vouchers')) {
            Schema::create('vouchers', function (Blueprint $table) {
                $table->id();
                $table->string('code', 50)->unique();
                $table->enum('discount_type', ['fixed', 'percent'])->default('fixed');
                $table->integer('discount_value')->default(0);
                $table->integer('min_order_amount')->default(0);
                $table->integer('max_discount')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vouchers');
        Schema::dropIfExists('loyalty_settings');
    }
};