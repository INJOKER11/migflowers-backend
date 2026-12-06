<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A bouquet sent to someone else needs that person's phone as well as the
     * customer's — without it the courier and the shop had one number between
     * them and called the recipient about the order. `for_self` records the
     * customer's explicit choice; null means an order from before it was asked.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('recipient_phone')->nullable()->after('recipient_name');
            $table->boolean('for_self')->nullable()->after('recipient_phone');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['recipient_phone', 'for_self']);
        });
    }
};
