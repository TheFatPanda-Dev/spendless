<?php

use App\Models\User;
use App\Services\Transfers\TransferMatcher;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transfers between your own accounts: a transaction can name the other account
 * (transfer_account_id) and, once the matching transaction on that account is found,
 * point at it (transfer_partner_id; both sides point at each other).
 *
 * transfer_matches holds the pairs that need the user: suggested ones wait for
 * Link or "Not a transfer", dismissed ones are never suggested or linked again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_transactions', function (Blueprint $table) {
            $table->foreignId('transfer_account_id')->nullable()->after('category_manually_set')
                ->constrained('bank_accounts')->nullOnDelete();
            $table->foreignId('transfer_partner_id')->nullable()->after('transfer_account_id')
                ->constrained('bank_transactions')->nullOnDelete();
        });

        Schema::create('transfer_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outgoing_transaction_id')->constrained('bank_transactions')->cascadeOnDelete();
            $table->foreignId('incoming_transaction_id')->constrained('bank_transactions')->cascadeOnDelete();
            $table->string('status', 16);
            $table->timestamps();

            $table->unique(['outgoing_transaction_id', 'incoming_transaction_id']);
            $table->index(['user_id', 'status']);
        });

        User::query()->each(fn (User $user) => app(TransferMatcher::class)->match($user));
    }

    public function down(): void
    {
        Schema::dropIfExists('transfer_matches');

        Schema::table('bank_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('transfer_partner_id');
            $table->dropConstrainedForeignId('transfer_account_id');
        });
    }
};
