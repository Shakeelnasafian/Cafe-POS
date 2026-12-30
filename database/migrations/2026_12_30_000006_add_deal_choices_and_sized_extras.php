<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "1 Large Pizza" in a deal: the buyer picks one of the options. Without options the item is fixed.
        Schema::table('deal_items', fn (Blueprint $table) => $table->string('label')->nullable());
        Schema::create('deal_item_options', function (Blueprint $table) {
            $table->foreignId('deal_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $table->primary(['deal_item_id', 'product_variant_id']);
        });
        // An extra whose price depends on the size is one extra per size.
        Schema::table('extras', function (Blueprint $table) {
            $table->string('for_size', 60)->nullable();
            $table->boolean('recipe_is_estimate')->default(false);
        });
        Schema::table('product_variants', fn (Blueprint $table) => $table->boolean('recipe_is_estimate')->default(false));
    }

    public function down(): void
    {
        Schema::table('product_variants', fn (Blueprint $table) => $table->dropColumn('recipe_is_estimate'));
        Schema::table('extras', fn (Blueprint $table) => $table->dropColumn(['for_size', 'recipe_is_estimate']));
        Schema::dropIfExists('deal_item_options');
        Schema::table('deal_items', fn (Blueprint $table) => $table->dropColumn('label'));
    }
};
