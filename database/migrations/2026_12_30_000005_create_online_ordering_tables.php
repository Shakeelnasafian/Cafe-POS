<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_areas', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->decimal('day_charge', 10, 2)->default(0);
            $table->decimal('night_charge', 10, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->decimal('delivery_charge', 10, 2)->default(0)->after('discount_amount');
            $table->string('customer_address', 500)->nullable()->after('customer_phone');
        });

        Schema::create('online_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            // Lets the customer follow the order without signing in. Long and random, so it cannot be guessed.
            $table->string('token', 40)->unique();
            $table->string('status', 20)->default('new')->index();
            $table->string('type', 10);
            $table->string('customer_name');
            $table->string('customer_phone', 20)->index();
            $table->string('address', 400)->nullable();
            $table->string('area')->nullable();
            $table->string('note')->nullable();
            $table->json('items');
            $table->decimal('subtotal', 14, 2);
            $table->decimal('delivery_charge', 10, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->string('payment_method', 20)->default('cod');
            $table->foreignId('sale_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reject_reason')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('accepted_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('online_orders');
        Schema::table('sales', fn (Blueprint $table) => $table->dropColumn(['delivery_charge', 'customer_address']));
        Schema::dropIfExists('delivery_areas');
    }
};
