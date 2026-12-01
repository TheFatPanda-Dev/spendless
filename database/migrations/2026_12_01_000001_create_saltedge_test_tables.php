<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Salt Edge test page only: one Salt Edge customer per SpendLess user, and a log of
 * the callbacks Salt Edge sends. Nothing here touches wallets, accounts or transactions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saltedge_test_customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('customer_id')->unique();
            $table->string('identifier');
            $table->timestamps();
        });

        Schema::create('saltedge_test_callbacks', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32);
            $table->string('customer_id')->nullable()->index();
            $table->string('connection_id')->nullable();
            $table->string('signature_status', 16);
            $table->json('payload');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saltedge_test_callbacks');
        Schema::dropIfExists('saltedge_test_customers');
    }
};
