<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

class AddRichMessageContentToUserChats extends Migration
{
    public function up()
    {
        Schema::table('user_chats', function (Blueprint $table) {
            $table->string('message_type', 20)->default('text')->after('msg');
            $table->json('location')->nullable()->after('message_type');
            $table->json('contact')->nullable()->after('location');
        });

        DB::table('user_chats')->whereNotNull('image')->whereNotNull('voice')->update(['message_type' => 'mixed']);
        DB::table('user_chats')->whereNotNull('image')->whereNull('voice')->update(['message_type' => 'image']);
        DB::table('user_chats')->whereNull('image')->whereNotNull('voice')->update(['message_type' => 'voice']);

        Schema::create('user_chat_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_chat_id')->constrained('user_chats')->onDelete('cascade');
            $table->string('type', 20); // image, video, document
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['user_chat_id', 'type']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('user_chat_attachments');
        Schema::table('user_chats', function (Blueprint $table) {
            $table->dropColumn(['message_type', 'location', 'contact']);
        });
    }
}
