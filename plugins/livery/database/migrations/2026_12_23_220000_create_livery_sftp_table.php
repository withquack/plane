<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** When each person set the SFTP password they have, which Settings says of it, as there is nothing else to tell it by. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('livery_sftp', function (Blueprint $table) {
            $table->unsignedInteger('user_id')->primary();
            $table->dateTime('at');

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        // Those set before this was kept are in the log of what was done.
        DB::table('livery_sftp')->insertUsing(['user_id', 'at'], DB::table('activity_logs')
            ->where('event', 'user:sftp-password')->whereIn('actor_id', DB::table('users')->select('id'))
            ->groupBy('actor_id')->selectRaw('actor_id, max(`timestamp`)'));
    }

    public function down(): void
    {
        Schema::dropIfExists('livery_sftp');
    }
};
