<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateWaWebTables extends Migration
{
    public function up()
    {
        Schema::create('wa_web_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('session_key', 100)->unique();
            $table->string('name')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('status', 30)->default('disconnected')->index();
            $table->longText('qr_code')->nullable();
            $table->timestamp('last_connected_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('wa_web_chats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wa_web_session_id')->constrained('wa_web_sessions')->onDelete('cascade');
            $table->string('jid', 120);
            $table->string('phone', 60)->nullable()->index();
            $table->string('name')->nullable();
            $table->unsignedInteger('unread_count')->default(0);
            $table->text('last_message')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->unique(['wa_web_session_id', 'jid']);
        });

        Schema::create('wa_web_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wa_web_session_id')->constrained('wa_web_sessions')->onDelete('cascade');
            $table->foreignId('wa_web_chat_id')->constrained('wa_web_chats')->onDelete('cascade');
            $table->string('message_id', 150)->index();
            $table->string('jid', 120)->index();
            $table->boolean('from_me')->default(false);
            $table->string('sender_phone', 60)->nullable();
            $table->string('message_type', 40)->default('text');
            $table->longText('body')->nullable();
            $table->text('media_url')->nullable();
            $table->string('status', 30)->default('received')->index();
            $table->timestamp('message_timestamp')->nullable();
            $table->longText('raw_payload')->nullable();
            $table->timestamps();

            $table->unique(['wa_web_session_id', 'message_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('wa_web_messages');
        Schema::dropIfExists('wa_web_chats');
        Schema::dropIfExists('wa_web_sessions');
    }
}
