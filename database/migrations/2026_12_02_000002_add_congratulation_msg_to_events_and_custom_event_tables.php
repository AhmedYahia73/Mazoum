<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddCongratulationMsgToEventsAndCustomEventTables extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (!Schema::hasColumn('events', 'congratulation_msg')) {
            Schema::table('events', function (Blueprint $table) {
                $table->boolean('congratulation_msg')->default(true);
            });
        }

        if (!Schema::hasColumn('custom_event', 'congratulation_msg')) {
            Schema::table('custom_event', function (Blueprint $table) {
                $table->boolean('congratulation_msg')->default(true);
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if (Schema::hasColumn('events', 'congratulation_msg')) {
            Schema::table('events', function (Blueprint $table) {
                $table->dropColumn('congratulation_msg');
            });
        }

        if (Schema::hasColumn('custom_event', 'congratulation_msg')) {
            Schema::table('custom_event', function (Blueprint $table) {
                $table->dropColumn('congratulation_msg');
            });
        }
    }
}
