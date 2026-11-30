<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dates the user sets on a subscription. The subscriptions themselves come from
 * expenses filed under the Subscriptions category, grouped by who was paid (key).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            // Runs until cancelled: no end date expected, so no warning.
            $table->boolean('ongoing')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
