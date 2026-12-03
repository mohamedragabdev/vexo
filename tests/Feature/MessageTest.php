<?php

use App\Models\Conversation;
use App\Models\Message;

test('authenticated user can send a message and a conversation is created', function () {
    $alice = createChatUser('+201001112222', 'Alice');
    createChatUser('+201003334444', 'Bob');

    $response = $this->withHeader('Authorization', 'Bearer '.chatToken($alice))
        ->postJson('/api/v1/send-message', [
            'receiver_phone' => '01003334444',
            'message' => 'Hello Bob',
        ]);

    $response->assertCreated()
        ->assertJsonPath('message', 'message sent successfully')
        ->assertJsonPath('data.message', 'Hello Bob')
        ->assertJsonPath('data.status', 'send');

    expect(Conversation::count())->toBe(1);
    expect(Message::count())->toBe(1);
});

test('sending twice to the same receiver reuses the conversation', function () {
    $alice = createChatUser('+201001112222', 'Alice');
    createChatUser('+201003334444', 'Bob');

    $headers = ['Authorization' => 'Bearer '.chatToken($alice)];

    $this->withHeaders($headers)->postJson('/api/v1/send-message', [
        'receiver_phone' => '01003334444',
        'message' => 'First',
    ])->assertCreated();

    $this->withHeaders($headers)->postJson('/api/v1/send-message', [
        'receiver_phone' => '01003334444',
        'message' => 'Second',
    ])->assertCreated();

    expect(Conversation::count())->toBe(1);
    expect(Message::count())->toBe(2);
});

test('sending into an existing conversation by id works for a participant', function () {
    $alice = createChatUser('+201001112222', 'Alice');
    createChatUser('+201003334444', 'Bob');

    $headers = ['Authorization' => 'Bearer '.chatToken($alice)];

    $first = $this->withHeaders($headers)->postJson('/api/v1/send-message', [
        'receiver_phone' => '01003334444',
        'message' => 'First',
    ])->assertCreated();

    $conversationId = $first->json('data.conversation_id');

    $this->withHeaders($headers)->postJson('/api/v1/send-message', [
        'receiver_phone' => '01003334444',
        'conversation_id' => $conversationId,
        'message' => 'Second',
    ])->assertCreated()
        ->assertJsonPath('data.conversation_id', $conversationId);

    expect(Conversation::count())->toBe(1);
    expect(Message::count())->toBe(2);
});

test('non-participant cannot inject a message into a conversation', function () {
    $alice = createChatUser('+201001112222', 'Alice');
    $bob = createChatUser('+201003334444', 'Bob');
    $carol = createChatUser('+201005556666', 'Carol');

    $conversation = Conversation::create([
        'sender_id' => $alice->id,
        'receiver_id' => $bob->id,
    ]);

    $this->withHeader('Authorization', 'Bearer '.chatToken($carol))
        ->postJson('/api/v1/send-message', [
            'receiver_phone' => '01003334444',
            'conversation_id' => $conversation->id,
            'message' => 'I should not be here',
        ])
        ->assertForbidden();

    expect(Message::count())->toBe(0);
});

test('receiver must be the other participant of the given conversation', function () {
    $alice = createChatUser('+201001112222', 'Alice');
    $bob = createChatUser('+201003334444', 'Bob');
    $carol = createChatUser('+201005556666', 'Carol');

    $conversation = Conversation::create([
        'sender_id' => $alice->id,
        'receiver_id' => $bob->id,
    ]);

    $this->withHeader('Authorization', 'Bearer '.chatToken($alice))
        ->postJson('/api/v1/send-message', [
            'receiver_phone' => '01005556666',
            'conversation_id' => $conversation->id,
            'message' => 'Wrong receiver',
        ])
        ->assertStatus(422);

    expect(Message::count())->toBe(0);
});

test('user cannot send a message to themself', function () {
    $alice = createChatUser('+201001112222', 'Alice');

    $this->withHeader('Authorization', 'Bearer '.chatToken($alice))
        ->postJson('/api/v1/send-message', [
            'receiver_phone' => '01001112222',
            'message' => 'Hello me',
        ])
        ->assertStatus(422);

    expect(Message::count())->toBe(0);
});

test('sending to an unknown phone returns 422 not 500', function () {
    $alice = createChatUser('+201001112222', 'Alice');

    $this->withHeader('Authorization', 'Bearer '.chatToken($alice))
        ->postJson('/api/v1/send-message', [
            'receiver_phone' => '01009998888',
            'message' => 'Hello ghost',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['receiver_phone']);

    expect(Message::count())->toBe(0);
});

test('sending without a message returns 422', function () {
    $alice = createChatUser('+201001112222', 'Alice');
    createChatUser('+201003334444', 'Bob');

    $this->withHeader('Authorization', 'Bearer '.chatToken($alice))
        ->postJson('/api/v1/send-message', [
            'receiver_phone' => '01003334444',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['message']);

    expect(Message::count())->toBe(0);
});

test('sending a message longer than 500 characters returns 422', function () {
    $alice = createChatUser('+201001112222', 'Alice');
    createChatUser('+201003334444', 'Bob');

    $this->withHeader('Authorization', 'Bearer '.chatToken($alice))
        ->postJson('/api/v1/send-message', [
            'receiver_phone' => '01003334444',
            'message' => str_repeat('a', 501),
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['message']);

    expect(Message::count())->toBe(0);
});

test('sending without a receiver phone returns 422', function () {
    $alice = createChatUser('+201001112222', 'Alice');

    $this->withHeader('Authorization', 'Bearer '.chatToken($alice))
        ->postJson('/api/v1/send-message', [
            'message' => 'Hello nobody',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['receiver_phone']);
});

test('guest cannot send a message', function () {
    $this->postJson('/api/v1/send-message', [
        'receiver_phone' => '01003334444',
        'message' => 'Hello',
    ])->assertUnauthorized();
});

test('author can update their own message', function () {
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
        'message' => 'Original',
        'status' => 'send',
    ]);

    $this->withHeader('Authorization', 'Bearer '.chatToken($alice))
        ->putJson('/api/v1/update-message/'.$message->id, [
            'message' => 'Edited',
        ])
        ->assertOk()
        ->assertJsonPath('data.message', 'Edited');

    expect($message->fresh()->message)->toBe('Edited');
});

test('non-author cannot update a message', function () {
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
        'message' => 'Original',
        'status' => 'send',
    ]);

    $this->withHeader('Authorization', 'Bearer '.chatToken($bob))
        ->putJson('/api/v1/update-message/'.$message->id, [
            'message' => 'Hijacked',
        ])
        ->assertForbidden();

    expect($message->fresh()->message)->toBe('Original');
});

test('updating a message with an empty body returns 422', function () {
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
        'message' => 'Original',
        'status' => 'send',
    ]);

    $this->withHeader('Authorization', 'Bearer '.chatToken($alice))
        ->putJson('/api/v1/update-message/'.$message->id, [
            'message' => '',
        ])
        ->assertStatus(422);
});

test('updating a nonexistent message returns 404', function () {
    $alice = createChatUser('+201001112222', 'Alice');

    $this->withHeader('Authorization', 'Bearer '.chatToken($alice))
        ->putJson('/api/v1/update-message/999999', [
            'message' => 'Edited',
        ])
        ->assertNotFound();
});

test('author can delete their own message', function () {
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
        'message' => 'Delete me',
        'status' => 'send',
    ]);

    $this->withHeader('Authorization', 'Bearer '.chatToken($alice))
        ->deleteJson('/api/v1/delete-message/'.$message->id)
        ->assertOk()
        ->assertJsonPath('message', 'successful deleted');

    expect(Message::find($message->id))->toBeNull();
});

test('non-author cannot delete a message', function () {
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
        'message' => 'Not yours',
        'status' => 'send',
    ]);

    $this->withHeader('Authorization', 'Bearer '.chatToken($bob))
        ->deleteJson('/api/v1/delete-message/'.$message->id)
        ->assertForbidden();

    expect(Message::find($message->id))->not->toBeNull();
});

test('deleting a nonexistent message returns 404', function () {
    $alice = createChatUser('+201001112222', 'Alice');

    $this->withHeader('Authorization', 'Bearer '.chatToken($alice))
        ->deleteJson('/api/v1/delete-message/999999')
        ->assertNotFound();
});
