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
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100)->default('Main Wallet');
            $table->string('currency', 3)->default('USD');
            $table->decimal('balance', 15, 2)->default('0.00');
            $table->string('status', 20)->default('active');
            $table->boolean('is_primary')->default(true);
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'is_primary']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE wallets ADD CONSTRAINT wallets_balance_non_negative CHECK (balance >= 0)');
            DB::statement('CREATE UNIQUE INDEX wallets_user_primary_unique ON wallets (user_id) WHERE is_primary = true');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('wallets');
    }
};
