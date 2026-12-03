<?php

test('registration succeeds without any otp field', function () {
    $response = $this->postJson('/api/v1/register', [
        'name' => 'Ahmed',
        'phone' => '01012345678',
        'password' => 'password123',
    ]);

    $response->assertCreated()
        ->assertJsonPath('message', 'successful registered')
        ->assertJsonPath('user.phone', '+201012345678');

    expect($response->json())->not->toHaveKey('otp');
});

test('duplicate registration returns 422', function () {
    createChatUser('+201012345678', 'Ahmed');

    $this->postJson('/api/v1/register', [
        'name' => 'Ahmed',
        'phone' => '01012345678',
        'password' => 'password123',
    ])->assertStatus(422);
});

test('registration is throttled at 10 requests per minute', function () {
    $last = null;

    for ($i = 0; $i < 11; $i++) {
        $last = $this->postJson('/api/v1/register', [
            'name' => 'User '.$i,
            'phone' => '01000000'.str_pad((string) (100 + $i), 3, '0', STR_PAD_LEFT),
            'password' => 'password123',
        ]);
    }

    $last->assertStatus(429);
});

test('login with a wrong password returns 401', function () {
    createChatUser('+201012345678', 'Ahmed');

    $this->postJson('/api/v1/login', [
        'phone' => '01012345678',
        'password' => 'wrongpassword',
    ])->assertUnauthorized();
});

test('login with an unknown phone returns 401', function () {
    $this->postJson('/api/v1/login', [
        'phone' => '01009998888',
        'password' => 'password123',
    ])->assertUnauthorized();
});

test('login with valid credentials returns a token', function () {
    createChatUser('+201012345678', 'Ahmed');

    $this->postJson('/api/v1/login', [
        'phone' => '01012345678',
        'password' => 'password123',
    ])->assertOk()
        ->assertJsonStructure(['access_token', 'token_type', 'user']);
});

test('the send-otp endpoint no longer exists', function () {
    $this->postJson('/api/v1/send-otp', [
        'phone' => '01012345678',
    ])->assertNotFound();
});
