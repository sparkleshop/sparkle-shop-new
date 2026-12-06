<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('source')->default('manual');
            $table->string('sheet_code')->nullable();
            $table->unsignedInteger('stock_quantity')->nullable();
            $table->unsignedInteger('pending_sheet_delta')->default(0);
            $table->text('image_url')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('sheet_synced_at')->nullable();
            $table->unique(['source', 'sheet_code']);
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->string('product_code')->nullable();
        });

        Schema::table('settings', function (Blueprint $table): void {
            $table->decimal('sticker_price', 10, 2)->default(10.00);
            $table->unsignedInteger('low_stock_threshold')->default(5);
            $table->timestamp('sheet_last_synced_at')->nullable();
            $table->text('sheet_last_error')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table): void {
            $table->dropColumn(['sticker_price', 'low_stock_threshold', 'sheet_last_synced_at', 'sheet_last_error']);
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn('product_code');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropUnique(['source', 'sheet_code']);
            $table->dropColumn(['source', 'sheet_code', 'stock_quantity', 'pending_sheet_delta', 'image_url', 'is_active', 'sheet_synced_at']);
        });
    }
};
