<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateMazoumServicesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('mazoum_services', function (Blueprint $table) {
            $table->id();
            $table->string('logo')->nullable();
            $table->string('whats')->nullable();
            $table->string('instagram')->nullable();
            $table->text('description')->nullable();
            $table->json('previous_works')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->boolean('show_data')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('mazoum_services');
    }
}
