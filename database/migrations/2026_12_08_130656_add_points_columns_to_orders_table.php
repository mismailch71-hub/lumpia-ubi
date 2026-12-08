<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (!Schema::hasColumn('orders', 'points_used')) {
                    $table->integer('points_used')->default(0);
                }
                if (!Schema::hasColumn('orders', 'points_earned')) {
                    $table->integer('points_earned')->default(0);
                }
                if (!Schema::hasColumn('orders', 'points_awarded')) {
                    $table->boolean('points_awarded')->default(false);
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                $columns = array_filter([
                    Schema::hasColumn('orders', 'points_used') ? 'points_used' : null,
                    Schema::hasColumn('orders', 'points_earned') ? 'points_earned' : null,
                    Schema::hasColumn('orders', 'points_awarded') ? 'points_awarded' : null,
                ]);

                if (!empty($columns)) {
                    $table->dropColumn($columns);
                }
            });
        }
    }
};