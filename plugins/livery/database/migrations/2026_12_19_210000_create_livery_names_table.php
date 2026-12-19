<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** People's names (QuackHost\Livery\People), as the account provider they log in through has them: Pelican's user has none. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('livery_names', function (Blueprint $table) {
            $table->unsignedInteger('user_id')->primary();
            $table->string('name');

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('livery_names');
    }
};
