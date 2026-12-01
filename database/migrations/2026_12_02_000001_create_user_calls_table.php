<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateUserCallsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('user_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onUpdate('cascade')->onDelete('cascade');
            $table->string('caller_type', 20)->comment('user | admin | employee');
            $table->unsignedBigInteger('caller_id');
            $table->string('channel_name', 100)->unique();
            $table->string('call_type', 20)->default('voice')->comment('voice | video');
            $table->string('status', 20)->default('ringing')->comment('ringing | accepted | ended | rejected | missed | busy | cancelled');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('ended_by_type', 20)->nullable();
            $table->unsignedBigInteger('ended_by_id')->nullable();
            $table->string('end_reason', 20)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['channel_name', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('user_calls');
    }
}
