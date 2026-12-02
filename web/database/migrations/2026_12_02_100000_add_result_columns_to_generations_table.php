<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('generations', function (Blueprint $table) {
            $table->text('image_url')->nullable();
            $table->timestamp('image_url_expires_at')->nullable();
            $table->json('usage')->nullable();
            $table->bigInteger('cost_nanodollars')->nullable();
            $table->bigInteger('charge_nanodollars')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('next_submit_at')->nullable();

            $table->index(['status', 'updated_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('generations', function (Blueprint $table) {
            $table->dropIndex(['status', 'updated_at']);
            $table->dropColumn([
                'image_url',
                'image_url_expires_at',
                'usage',
                'cost_nanodollars',
                'charge_nanodollars',
                'completed_at',
                'next_submit_at',
            ]);
        });
    }
};
