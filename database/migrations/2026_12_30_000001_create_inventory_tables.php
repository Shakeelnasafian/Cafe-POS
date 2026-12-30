<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Quantities are always in base units (g, ml, pcs); see App\Support\Units. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_items', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category', 30)->default('ingredient')->index();
            $table->string('unit', 10);
            $table->decimal('stock', 16, 3)->default(0);
            $table->decimal('low_stock_level', 16, 3)->default(0);
            $table->decimal('average_cost', 18, 6)->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_item_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->decimal('quantity', 16, 3);
            $table->decimal('balance_after', 16, 3);
            $table->decimal('unit_cost', 18, 6)->default(0);
            $table->string('reference_type', 30)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('occurred_at');
            $table->date('business_date');
            $table->index(['inventory_item_id', 'id']);
            $table->index(['business_date', 'type']);
            // The database itself refuses a second deduction for the same sale and item.
            $table->unique(['reference_type', 'reference_id', 'type', 'inventory_item_id'], 'stock_movements_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('inventory_items');
    }
};
