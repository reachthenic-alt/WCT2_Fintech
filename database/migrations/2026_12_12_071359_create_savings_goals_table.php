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
        Schema::create('savings_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wallet_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->decimal('target_amount', 15, 2);
            $table->decimal('current_amount', 15, 2)->default('0.00');
            $table->date('target_date')->nullable();
            $table->string('status', 20)->default('active');
            $table->string('color', 20)->default('#0F766E');
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE savings_goals ADD CONSTRAINT savings_goals_target_positive CHECK (target_amount > 0)');
            DB::statement('ALTER TABLE savings_goals ADD CONSTRAINT savings_goals_current_non_negative CHECK (current_amount >= 0)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('savings_goals');
    }
};
