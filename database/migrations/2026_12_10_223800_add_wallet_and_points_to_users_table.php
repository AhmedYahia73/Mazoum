<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddWalletAndPointsToUsersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'wallet')) {
                $table->decimal('wallet', 12, 2)->default(0)->after('balance');
            }
            if (!Schema::hasColumn('users', 'points')) {
                $table->integer('points')->default(0)->after('wallet');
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
        Schema::table('users', function (Blueprint $table) {
            $columns = [];
            if (Schema::hasColumn('users', 'wallet')) {
                $columns[] = 'wallet';
            }
            if (Schema::hasColumn('users', 'points')) {
                $columns[] = 'points';
            }
            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
}
