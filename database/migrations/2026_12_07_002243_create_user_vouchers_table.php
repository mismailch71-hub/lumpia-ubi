<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vouchers') && !Schema::hasColumn('vouchers', 'points_cost')) {
            Schema::table('vouchers', function (Blueprint $table) {
                $table->integer('points_cost')->default(10)->after('discount_value');
            });
        }

        if (!Schema::hasTable('user_vouchers')) {
            Schema::create('user_vouchers', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('voucher_id')->nullable();
                $table->string('code', 50);
                $table->enum('discount_type', ['fixed', 'percent'])->default('fixed');
                $table->integer('discount_value')->default(0);
                $table->integer('min_order_amount')->default(0);
                $table->integer('max_discount')->nullable();
                $table->integer('points_spent')->default(0);
                $table->boolean('is_used')->default(false);
                $table->timestamp('used_at')->nullable();
                $table->unsignedBigInteger('used_order_id')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'is_used']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_vouchers');

        if (Schema::hasTable('vouchers') && Schema::hasColumn('vouchers', 'points_cost')) {
            Schema::table('vouchers', function (Blueprint $table) {
                $table->dropColumn('points_cost');
            });
        }
    }
};