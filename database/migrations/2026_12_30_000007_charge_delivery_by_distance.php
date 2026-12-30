<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_areas', fn (Blueprint $table) => $table->dropColumn(['day_charge', 'night_charge']));
        Schema::table('delivery_areas', fn (Blueprint $table) => $table->decimal('km', 5, 1)->default(0));
    }

    public function down(): void
    {
        Schema::table('delivery_areas', fn (Blueprint $table) => $table->dropColumn('km'));
        Schema::table('delivery_areas', function (Blueprint $table) {
            $table->decimal('day_charge', 10, 2)->default(0);
            $table->decimal('night_charge', 10, 2)->default(0);
        });
    }
};
