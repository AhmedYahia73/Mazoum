<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddUserIdToReservationTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('reservation', function (Blueprint $table) {
            if (!Schema::hasColumn('reservation', 'user_id')) {
                $table->unsignedBigInteger('user_id')->nullable()->after('order_id');
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('reservation', function (Blueprint $table) {
            if (Schema::hasColumn('reservation', 'user_id')) {
                $table->dropColumn('user_id');
            }
        });
    }
}
