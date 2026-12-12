<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddMetaStatusColumnsToWattsChatsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('watts_chats', function (Blueprint $table) {
            $table->string('status', 30)->nullable()->after('is_sent_by_me')->index();
            $table->string('message_type', 50)->nullable()->after('status');
            $table->timestamp('sent_at')->nullable()->after('message_type');
            $table->timestamp('delivered_at')->nullable()->after('sent_at');
            $table->timestamp('read_at')->nullable()->after('delivered_at');
            $table->timestamp('failed_at')->nullable()->after('read_at');
            $table->string('error_code', 50)->nullable()->after('failed_at');
            $table->text('error_message')->nullable()->after('error_code');
            $table->longText('meta_payload')->nullable()->after('error_message');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('watts_chats', function (Blueprint $table) {
            $table->dropColumn([
                'status',
                'message_type',
                'sent_at',
                'delivered_at',
                'read_at',
                'failed_at',
                'error_code',
                'error_message',
                'meta_payload',
            ]);
        });
    }
}
