<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddReminderTemplateToEventUsersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('event_users', function (Blueprint $table) {
            if (!Schema::hasColumn('event_users', 'reminder_template')) {
                $table->string('reminder_template', 50)->nullable()->after('remeber_at');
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
        Schema::table('event_users', function (Blueprint $table) {
            if (Schema::hasColumn('event_users', 'reminder_template')) {
                $table->dropColumn('reminder_template');
            }
        });
    }
}
