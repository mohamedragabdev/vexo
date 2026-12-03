<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check values meet certain conditions. The
| "expect()" function gives you access to "expectations" methods that you can use to assert
| different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check values meet certain conditions. The
| "expect()" function gives you access to "expectations" methods that you can use to assert
| different things. Of course, you may extend the Expectation API at any time.
|
*/

function something()
{
    // ..
}

/*
|--------------------------------------------------------------------------
| Chat test helpers
|--------------------------------------------------------------------------
*/

function createChatUser(string $phone, ?string $name = null): App\Models\User
{
    return App\Models\User::create([
        'id' => (string) Illuminate\Support\Str::uuid(),
        'name' => $name ?? 'User',
        'phone' => $phone,
        'password' => bcrypt('password123'),
    ]);
}

function chatToken(App\Models\User $user): string
{
    return $user->createToken('test')->plainTextToken;
}
