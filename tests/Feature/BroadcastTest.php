<?php

test('guest cannot authenticate to a broadcast channel', function () {
    $bob = createChatUser('+201003334444', 'Bob');

    $this->postJson('/api/broadcasting/auth', [
        'channel_name' => 'private-chat.'.$bob->id,
        'socket_id' => '123.456',
    ])->assertUnauthorized();
});

test('receiver can authenticate to their own chat channel', function () {
    $bob = createChatUser('+201003334444', 'Bob');

    $this->withHeader('Authorization', 'Bearer '.chatToken($bob))
        ->postJson('/api/broadcasting/auth', [
            'channel_name' => 'private-chat.'.$bob->id,
            'socket_id' => '123.456',
        ])
        ->assertOk()
        ->assertJsonStructure(['auth']);
});

test('another user cannot authenticate to someone elses chat channel', function () {
    $alice = createChatUser('+201001112222', 'Alice');
    $bob = createChatUser('+201003334444', 'Bob');

    $this->withHeader('Authorization', 'Bearer '.chatToken($alice))
        ->postJson('/api/broadcasting/auth', [
            'channel_name' => 'private-chat.'.$bob->id,
            'socket_id' => '123.456',
        ])
        ->assertForbidden();
});
