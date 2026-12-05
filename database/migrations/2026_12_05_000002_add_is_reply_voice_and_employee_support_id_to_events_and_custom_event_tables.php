<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIsReplyVoiceAndEmployeeSupportIdToEventsAndCustomEventTables extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('events', function (Blueprint $table) {
            if (!Schema::hasColumn('events', 'is_reply_voice')) {
                $table->boolean('is_reply_voice')->default(false);
            }
            if (!Schema::hasColumn('events', 'employee_support_id')) {
                $table->foreignId('employee_support_id')
                    ->nullable()
                    ->constrained('users')
                    ->onUpdate('cascade')
                    ->onDelete('set null');
            }
        });

        Schema::table('custom_event', function (Blueprint $table) {
            if (!Schema::hasColumn('custom_event', 'is_reply_voice')) {
                $table->boolean('is_reply_voice')->default(false);
            }
            if (!Schema::hasColumn('custom_event', 'employee_support_id')) {
                $table->foreignId('employee_support_id')
                    ->nullable()
                    ->constrained('users')
                    ->onUpdate('cascade')
                    ->onDelete('set null');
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
        Schema::table('events', function (Blueprint $table) {
            if (Schema::hasColumn('events', 'employee_support_id')) {
                $table->dropForeign(['employee_support_id']);
                $table->dropColumn('employee_support_id');
            }
            if (Schema::hasColumn('events', 'is_reply_voice')) {
                $table->dropColumn('is_reply_voice');
            }
        });

        Schema::table('custom_event', function (Blueprint $table) {
            if (Schema::hasColumn('custom_event', 'employee_support_id')) {
                $table->dropForeign(['employee_support_id']);
                $table->dropColumn('employee_support_id');
            }
            if (Schema::hasColumn('custom_event', 'is_reply_voice')) {
                $table->dropColumn('is_reply_voice');
            }
        });
    }
}
