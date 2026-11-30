<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class RemoveUserChatsAdminIdForeignKey extends Migration
{
    public function up()
    {
        Schema::table('user_chats', function (Blueprint $table) {
            $table->dropForeign(['admin_id']);
        });
    }

    public function down()
    {
        // The column may contain IDs from both `admin` and `users`, so restoring
        // a foreign key to either table would make valid chat rows fail again.
    }
}
