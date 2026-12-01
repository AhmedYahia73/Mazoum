<?php

namespace Tests\Feature;

use App\Events\UserCallEvent;
use App\Models\Admin;
use App\Models\User;
use App\Models\UserCall;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UserCallContractTest extends TestCase
{
    protected $customer;
    protected $otherCustomer;
    protected $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        Config::set('agora.app_id', '970ca35de60c4464a8038a14ec10882d');
        Config::set('agora.app_certificate', '5cfd2fd1755d40ecb72977518be15d3b');
        Config::set('broadcasting.default', 'pusher');
        Config::set('broadcasting.connections.pusher.key', 'test_pusher_key');
        Config::set('broadcasting.connections.pusher.secret', 'test_pusher_secret');
        Config::set('broadcasting.connections.pusher.app_id', '123456');

        Schema::dropAllTables();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('mobile')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('token')->nullable();
            $table->string('user_type')->default('user');
            $table->unsignedBigInteger('offer_id')->nullable();
            $table->integer('custom_invetaion')->default(0);
            $table->integer('send_custom_invetaion')->default(0);
            $table->timestamps();
        });

        Schema::create('admin', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('remember_token')->nullable();
            $table->timestamps();
        });

        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->string('ar_name')->nullable();
            $table->string('en_name')->nullable();
            $table->timestamps();
        });

        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('assistant_id')->nullable();
            $table->unsignedBigInteger('scan_assistant_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('user_calls', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('caller_type', 20);
            $table->unsignedBigInteger('caller_id');
            $table->string('channel_name', 100)->unique();
            $table->string('call_type', 20)->default('voice');
            $table->string('status', 20)->default('ringing');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('ended_by_type', 20)->nullable();
            $table->unsignedBigInteger('ended_by_id')->nullable();
            $table->string('end_reason', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        $this->customer = User::create([
            'name'      => 'Customer 42',
            'token'     => 'cust_token_42',
            'user_type' => 'user',
        ]);

        $this->otherCustomer = User::create([
            'name'      => 'Customer 99',
            'token'     => 'cust_token_99',
            'user_type' => 'user',
        ]);

        $this->admin = Admin::create([
            'name'  => 'الدعم الفني',
            'email' => 'admin@mazoom.online',
        ]);
        $this->admin->remember_token = $this->admin->createToken('admin')->plainTextToken;
    }

    public function test_voice_call_start_accept_and_end_flow()
    {
        Event::fake([UserCallEvent::class]);

        // 1. Customer starts voice call (ignores any client-supplied user_id)
        $startRes = $this->withHeaders(['token' => $this->customer->token])
            ->postJson('/api/user/user_chat/call/start', [
                'call_type' => 'voice',
                'user_id'   => $this->otherCustomer->id,
            ]);

        $startRes->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data'   => [
                    'app_id' => '970ca35de60c4464a8038a14ec10882d',
                    'uid'    => $this->customer->id,
                ],
            ]);

        $channelName = $startRes->json('data.channel_name');
        $this->assertNotEmpty($channelName);
        $this->assertNotEmpty($startRes->json('data.token'));

        Event::assertDispatched(UserCallEvent::class, function ($event) use ($channelName) {
            $payload = $event->broadcastWith();
            return $event->userId === $this->customer->id
                && $payload['action'] === 'incoming'
                && $payload['channel_name'] === $channelName
                && $payload['call_type'] === 'voice';
        });

        // 2. Admin accepts the call
        $acceptRes = $this->withHeaders(['Authorization' => 'Bearer ' . $this->admin->remember_token])
            ->postJson('/api/admin/user_chat/call/token', [
                'channel_name' => $channelName,
            ]);

        $acceptRes->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data'   => [
                    'app_id'       => '970ca35de60c4464a8038a14ec10882d',
                    'channel_name' => $channelName,
                ],
            ]);
        $this->assertNotEquals($this->customer->id, $acceptRes->json('data.uid'));

        Event::assertDispatched(UserCallEvent::class, function ($event) use ($channelName) {
            $payload = $event->broadcastWith();
            return $payload['action'] === 'accepted' && $payload['channel_name'] === $channelName;
        });

        // 3. Customer ends the call
        $endRes = $this->withHeaders(['token' => $this->customer->token])
            ->postJson('/api/user/user_chat/call/end', [
                'channel_name' => $channelName,
                'reason'       => 'ended',
            ]);

        $endRes->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data'   => [
                    'channel_name' => $channelName,
                    'status'       => 'ended',
                ],
            ]);

        Event::assertDispatchedTimes(UserCallEvent::class, 3);
    }

    public function test_video_call_start_accept_and_end_flow()
    {
        Event::fake([UserCallEvent::class]);

        // Admin starts video call to customer
        $startRes = $this->withHeaders(['Authorization' => 'Bearer ' . $this->admin->remember_token])
            ->postJson('/api/admin/user_chat/call/start', [
                'user_id'   => $this->customer->id,
                'call_type' => 'video',
            ]);

        $startRes->assertStatus(200);
        $channelName = $startRes->json('data.channel_name');

        // Customer accepts via token endpoint
        $acceptRes = $this->withHeaders(['token' => $this->customer->token])
            ->postJson('/api/user/user_chat/call/token', [
                'channel_name' => $channelName,
            ]);

        $acceptRes->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data'   => [
                    'channel_name' => $channelName,
                    'uid'          => $this->customer->id,
                ],
            ]);

        // End call
        $this->withHeaders(['token' => $this->customer->token])
            ->postJson('/api/user/user_chat/call/end', [
                'channel_name' => $channelName,
                'reason'       => 'ended',
            ])
            ->assertStatus(200);
    }

    public function test_cancel_and_duplicate_end_are_idempotent()
    {
        Event::fake([UserCallEvent::class]);

        $startRes = $this->withHeaders(['token' => $this->customer->token])
            ->postJson('/api/user/user_chat/call/start', ['call_type' => 'voice'])
            ->assertStatus(200);

        $channelName = $startRes->json('data.channel_name');

        // First cancel
        $this->withHeaders(['token' => $this->customer->token])
            ->postJson('/api/user/user_chat/call/end', [
                'channel_name' => $channelName,
                'reason'       => 'cancelled',
            ])
            ->assertStatus(200)
            ->assertJson(['status' => true, 'data' => ['status' => 'cancelled']]);

        // Duplicate cancel must succeed idempotently without broadcasting duplicate event
        $this->withHeaders(['token' => $this->customer->token])
            ->postJson('/api/user/user_chat/call/end', [
                'channel_name' => $channelName,
                'reason'       => 'cancelled',
            ])
            ->assertStatus(200)
            ->assertJson(['status' => true, 'data' => ['status' => 'cancelled']]);

        Event::assertDispatchedTimes(UserCallEvent::class, 2); // incoming + cancelled only once
        $this->assertEquals(1, UserCall::where('channel_name', $channelName)->count());
    }

    public function test_reject_incoming_and_missed_call_close_call_state()
    {
        Event::fake([UserCallEvent::class]);

        $startRes = $this->withHeaders(['Authorization' => 'Bearer ' . $this->admin->remember_token])
            ->postJson('/api/admin/user_chat/call/start', [
                'user_id'   => $this->customer->id,
                'call_type' => 'voice',
            ])
            ->assertStatus(200);

        $channelName = $startRes->json('data.channel_name');

        $this->withHeaders(['token' => $this->customer->token])
            ->postJson('/api/user/user_chat/call/end', [
                'channel_name' => $channelName,
                'reason'       => 'rejected',
            ])
            ->assertStatus(200)
            ->assertJson(['status' => true, 'data' => ['status' => 'rejected']]);

        // Trying to accept after rejection returns 404
        $this->withHeaders(['token' => $this->customer->token])
            ->postJson('/api/user/user_chat/call/token', [
                'channel_name' => $channelName,
            ])
            ->assertStatus(404);

        // Start another call and mark missed
        $start2 = $this->withHeaders(['token' => $this->customer->token])
            ->postJson('/api/user/user_chat/call/start', ['call_type' => 'voice'])
            ->assertStatus(200);

        $this->withHeaders(['token' => $this->customer->token])
            ->postJson('/api/user/user_chat/call/end', [
                'channel_name' => $start2->json('data.channel_name'),
                'reason'       => 'missed',
            ])
            ->assertStatus(200)
            ->assertJson(['status' => true, 'data' => ['status' => 'missed']]);
    }

    public function test_busy_user_blocks_concurrent_call()
    {
        Event::fake([UserCallEvent::class]);

        $this->withHeaders(['token' => $this->customer->token])
            ->postJson('/api/user/user_chat/call/start', ['call_type' => 'voice'])
            ->assertStatus(200);

        // Second concurrent call while first is active returns 409
        $this->withHeaders(['Authorization' => 'Bearer ' . $this->admin->remember_token])
            ->postJson('/api/admin/user_chat/call/start', [
                'user_id'   => $this->customer->id,
                'call_type' => 'voice',
            ])
            ->assertStatus(409)
            ->assertJson(['status' => false]);
    }

    public function test_user_cannot_access_another_users_call_or_channel()
    {
        Event::fake([UserCallEvent::class]);

        $startRes = $this->withHeaders(['token' => $this->customer->token])
            ->postJson('/api/user/user_chat/call/start', ['call_type' => 'voice'])
            ->assertStatus(200);

        $channelName = $startRes->json('data.channel_name');

        // Another user attempting to get token or end customer's call -> 403
        $this->withHeaders(['token' => $this->otherCustomer->token])
            ->postJson('/api/user/user_chat/call/token', ['channel_name' => $channelName])
            ->assertStatus(403);

        $this->withHeaders(['token' => $this->otherCustomer->token])
            ->postJson('/api/user/user_chat/call/end', ['channel_name' => $channelName, 'reason' => 'ended'])
            ->assertStatus(403);

        // Unauthorized private-channel subscription -> 403
        $this->withHeaders(['token' => $this->otherCustomer->token])
            ->postJson('/api/broadcasting/auth', [
                'channel_name' => 'private-user-chat.' . $this->customer->id,
                'socket_id'    => '12345.67890',
            ])
            ->assertStatus(403);

        // Authorized private-channel subscription -> 200 with {"auth": "KEY:SIGNATURE"}
        $authRes = $this->withHeaders(['token' => $this->customer->token])
            ->postJson('/api/broadcasting/auth', [
                'channel_name' => 'private-user-chat.' . $this->customer->id,
                'socket_id'    => '12345.67890',
            ])
            ->assertStatus(200);

        $this->assertStringStartsWith('test_pusher_key:', $authRes->json('auth'));
    }

    public function test_validation_and_unauthenticated_error_codes()
    {
        $this->postJson('/api/user/user_chat/call/start', ['call_type' => 'voice'])
            ->assertStatus(401)
            ->assertJson(['status' => false]);

        $this->postJson('/api/broadcasting/auth', [
            'channel_name' => 'private-user-chat.1',
            'socket_id'    => '12345.67890',
        ])->assertStatus(401);

        $this->withHeaders(['token' => $this->customer->token])
            ->postJson('/api/user/user_chat/call/start', ['call_type' => 'invalid'])
            ->assertStatus(422);

        $this->withHeaders(['token' => $this->customer->token])
            ->postJson('/api/user/user_chat/call/token', [])
            ->assertStatus(422);

        $this->withHeaders(['token' => $this->customer->token])
            ->postJson('/api/user/user_chat/call/end', ['channel_name' => 'non_existent_channel', 'reason' => 'ended'])
            ->assertStatus(404);
    }
}
