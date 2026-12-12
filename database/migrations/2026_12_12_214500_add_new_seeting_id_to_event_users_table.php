<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddNewSeetingIdToEventUsersTable extends Migration
{
    public function up()
    {
        Schema::table('event_users', function (Blueprint $table) {
            $table->unsignedBigInteger('new_seeting_id')->nullable()->after('phone_number')->index();
        });
    }

    public function down()
    {
        Schema::table('event_users', function (Blueprint $table) {
            $table->dropColumn('new_seeting_id');
        });
    }
}
