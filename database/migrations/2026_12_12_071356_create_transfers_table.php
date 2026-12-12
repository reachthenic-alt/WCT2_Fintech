<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('receiver_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('sender_wallet_id')->nullable()->constrained('wallets')->nullOnDelete();
            $table->foreignId('receiver_wallet_id')->nullable()->constrained('wallets')->nullOnDelete();
            $table->decimal('amount', 15, 2);
            $table->string('reference', 64)->unique();
            $table->string('note', 255)->nullable();
            $table->string('status', 20)->default('completed');
            $table->timestamp('executed_at');
            $table->timestamps();

            $table->index(['sender_user_id', 'executed_at']);
            $table->index(['receiver_user_id', 'executed_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE transfers ADD CONSTRAINT transfers_amount_positive CHECK (amount > 0)');
            DB::statement('ALTER TABLE transfers ADD CONSTRAINT transfers_different_users CHECK (sender_user_id IS NULL OR receiver_user_id IS NULL OR sender_user_id <> receiver_user_id)');
            DB::statement('ALTER TABLE transfers ADD CONSTRAINT transfers_different_wallets CHECK (sender_wallet_id IS NULL OR receiver_wallet_id IS NULL OR sender_wallet_id <> receiver_wallet_id)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transfers');
    }
};
