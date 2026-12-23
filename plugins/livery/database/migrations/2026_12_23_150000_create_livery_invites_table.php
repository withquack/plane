<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Invites to a server's staff (QuackHost\Livery\Invite), from when each is sent until a month after it is over. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('livery_invites', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('server_id');
            $table->unsignedInteger('sender_id')->nullable();
            $table->string('email');
            $table->json('permissions');
            // The token's hash: the token itself is in the email alone.
            $table->char('token', 64)->unique();
            $table->dateTime('sent_at');
            $table->dateTime('ended_at')->nullable();
            $table->unsignedInteger('taken_by')->nullable();

            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->foreign('sender_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('taken_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('livery_invites');
    }
};
