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
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('slug', 100);
            $table->string('type', 20);
            $table->string('icon', 50)->nullable();
            $table->string('color', 20)->default('#0F766E');
            $table->boolean('is_system')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'type']);
            $table->index(['is_system', 'type']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX categories_system_type_slug_unique ON categories (type, slug) WHERE user_id IS NULL');
            DB::statement('CREATE UNIQUE INDEX categories_user_type_slug_unique ON categories (user_id, type, slug) WHERE user_id IS NOT NULL');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
