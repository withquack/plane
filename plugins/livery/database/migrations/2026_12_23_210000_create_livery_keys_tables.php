<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What is kept of API keys beside Pelican's own (QuackHost\Livery\Keys). */
return new class extends Migration
{
    public function up(): void
    {
        // Where a key was last turned away and when, until its maker has answered, and where they said it stays out.
        Schema::create('livery_turned_keys', function (Blueprint $table) {
            $table->unsignedInteger('api_key_id')->primary();
            $table->string('address', 45)->nullable();
            $table->dateTime('at')->nullable();
            $table->json('left_out');

            $table->foreign('api_key_id')->references('id')->on('api_keys')->cascadeOnDelete();
        });

        // Someone's keys that went all at once, by name, until they have one again.
        Schema::create('livery_gone_keys', function (Blueprint $table) {
            $table->unsignedInteger('user_id')->primary();
            $table->json('names');
            $table->string('why', 20);
            $table->dateTime('at');

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('livery_gone_keys');
        Schema::dropIfExists('livery_turned_keys');
    }
};
