<?php

use App\Models\Conversation;
use App\Models\Message;

test('conversation list is paginated at 15 per page', function () {
    $alice = createChatUser('+201001112222', 'Alice');

    for ($i = 0; $i < 16; $i++) {
        $other = createChatUser('+2010000000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'User '.$i);
        Conversation::create([
            'sender_id' => $alice->id,
            'receiver_id' => $other->id,
        ]);
    }

    $this->withHeader('Authorization', 'Bearer '.chatToken($alice))
        ->getJson('/api/v1/conversation')
        ->assertOk()
        ->assertJsonCount(15, 'data')
        ->assertJsonPath('meta.per_page', 15)
        ->assertJsonPath('meta.total', 16);
});

test('listing conversations marks incoming sent messages as received', function () {
    $alice = createChatUser('+201001112222', 'Alice');
    $bob = createChatUser('+201003334444', 'Bob');

    $conversation = Conversation::create([
        'sender_id' => $alice->id,
        'receiver_id' => $bob->id,
    ]);

    $message = Message::create([
        'sender_id' => $alice->id,
        'receiver_id' => $bob->id,
        'conversation_id' => $conversation->id,
        'message' => 'Hello Bob',
        'status' => 'send',
    ]);

    $this->withHeader('Authorization', 'Bearer '.chatToken($bob))
        ->getJson('/api/v1/conversation')
        ->assertOk();

    expect($message->fresh()->status)->toBe('received');
});

test('conversation name shows the other party to the receiver', function () {
    $alice = createChatUser('+201001112222', 'Alice');
    $bob = createChatUser('+201003334444', 'Bob');

    Conversation::create([
        'sender_id' => $alice->id,
        'receiver_id' => $bob->id,
    ]);

    $this->withHeader('Authorization', 'Bearer '.chatToken($bob))
        ->getJson('/api/v1/conversation')
        ->assertOk()
        ->assertJsonFragment(['conversation_name' => 'Alice']);
});

test('opening a conversation marks incoming messages as seen', function () {
    $alice = createChatUser('+201001112222', 'Alice');
    $bob = createChatUser('+201003334444', 'Bob');

    $conversation = Conversation::create([
        'sender_id' => $alice->id,
        'receiver_id' => $bob->id,
    ]);

    $message = Message::create([
        'sender_id' => $alice->id,
        'receiver_id' => $bob->id,
        'conversation_id' => $conversation->id,
        'message' => 'Hello Bob',
        'status' => 'send',
    ]);

    $this->withHeader('Authorization', 'Bearer '.chatToken($bob))
        ->getJson('/api/v1/conversation/'.$conversation->id)
        ->assertOk()
        ->assertJsonPath('data.latest_message.message', 'Hello Bob');

    expect($message->fresh()->status)->toBe('seen');
});

test('non-participant cannot view a conversation', function () {
    $alice = createChatUser('+201001112222', 'Alice');
    $bob = createChatUser('+201003334444', 'Bob');
    $carol = createChatUser('+201005556666', 'Carol');

    $conversation = Conversation::create([
        'sender_id' => $alice->id,
        'receiver_id' => $bob->id,
    ]);

    $this->withHeader('Authorization', 'Bearer '.chatToken($carol))
        ->getJson('/api/v1/conversation/'.$conversation->id)
        ->assertNotFound();
});

test('viewing a nonexistent conversation returns 404', function () {
    $alice = createChatUser('+201001112222', 'Alice');

    $this->withHeader('Authorization', 'Bearer '.chatToken($alice))
        ->getJson('/api/v1/conversation/999999')
        ->assertNotFound();
});

test('participant can delete a conversation', function () {
    $alice = createChatUser('+201001112222', 'Alice');
    $bob = createChatUser('+201003334444', 'Bob');

    $conversation = Conversation::create([
        'sender_id' => $alice->id,
        'receiver_id' => $bob->id,
    ]);

    $this->withHeader('Authorization', 'Bearer '.chatToken($alice))
        ->deleteJson('/api/v1/conversation/'.$conversation->id)
        ->assertOk();

    expect(Conversation::find($conversation->id))->toBeNull();
});

test('non-participant cannot delete a conversation', function () {
    $alice = createChatUser('+201001112222', 'Alice');
    $bob = createChatUser('+201003334444', 'Bob');
    $carol = createChatUser('+201005556666', 'Carol');

    $conversation = Conversation::create([
        'sender_id' => $alice->id,
        'receiver_id' => $bob->id,
    ]);

    $this->withHeader('Authorization', 'Bearer '.chatToken($carol))
        ->deleteJson('/api/v1/conversation/'.$conversation->id)
        ->assertNotFound();

    expect(Conversation::find($conversation->id))->not->toBeNull();
});

test('conversation messages endpoint is paginated', function () {
    $alice = createChatUser('+201001112222', 'Alice');
    $bob = createChatUser('+201003334444', 'Bob');

    $conversation = Conversation::create([
        'sender_id' => $alice->id,
        'receiver_id' => $bob->id,
    ]);

    foreach (['One', 'Two', 'Three'] as $text) {
        Message::create([
            'sender_id' => $alice->id,
            'receiver_id' => $bob->id,
            'conversation_id' => $conversation->id,
            'message' => $text,
            'status' => 'send',
        ]);
    }

    $this->withHeader('Authorization', 'Bearer '.chatToken($bob))
        ->getJson('/api/v1/conversation/'.$conversation->id.'/messages')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.per_page', 50);
});

test('non-participant cannot list conversation messages', function () {
    $alice = createChatUser('+201001112222', 'Alice');
    $bob = createChatUser('+201003334444', 'Bob');
    $carol = createChatUser('+201005556666', 'Carol');

    $conversation = Conversation::create([
        'sender_id' => $alice->id,
        'receiver_id' => $bob->id,
    ]);

    $this->withHeader('Authorization', 'Bearer '.chatToken($carol))
        ->getJson('/api/v1/conversation/'.$conversation->id.'/messages')
        ->assertNotFound();
});

test('creating a conversation via the resource route returns 404', function () {
    $alice = createChatUser('+201001112222', 'Alice');

    $this->withHeader('Authorization', 'Bearer '.chatToken($alice))
        ->postJson('/api/v1/conversation', [
            'receiver_id' => 'someone',
        ])
        ->assertNotFound();
});

test('updating a conversation via the resource route returns 404', function () {
    $alice = createChatUser('+201001112222', 'Alice');
    $bob = createChatUser('+201003334444', 'Bob');

    $conversation = Conversation::create([
        'sender_id' => $alice->id,
        'receiver_id' => $bob->id,
    ]);

    $this->withHeader('Authorization', 'Bearer '.chatToken($alice))
        ->putJson('/api/v1/conversation/'.$conversation->id, [
            'receiver_id' => $bob->id,
        ])
        ->assertNotFound();
});
