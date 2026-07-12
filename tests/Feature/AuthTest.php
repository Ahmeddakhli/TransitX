<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

test('a user can login and receives a token in the response envelope', function (): void {
    $user = User::factory()->create(['email' => 'passenger@example.com']);

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => 'passenger@example.com',
        'password' => 'password',
        'device_name' => 'iPhone 15 Pro',
    ]);

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonPath('message', 'Authenticated successfully')
        ->assertJsonStructure(['success', 'data' => ['token', 'user' => ['id', 'name', 'email', 'phone', 'type', 'locale']], 'message']);

    expect($response->json('data.token'))->toBeString()->not->toBeEmpty();
});

test('invalid credentials are rejected with 401', function (): void {
    User::factory()->create(['email' => 'passenger@example.com']);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'passenger@example.com',
        'password' => 'wrong-password',
        'device_name' => 'test',
    ])->assertStatus(401)->assertJsonPath('success', false);
});

test('the account locks after five failed attempts', function (): void {
    RateLimiter::clear('login:locked@example.com');
    User::factory()->create(['email' => 'locked@example.com']);

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/login', [
            'email' => 'locked@example.com',
            'password' => 'wrong-password',
            'device_name' => 'test',
        ])->assertStatus(401);
    }

    $this->postJson('/api/v1/auth/login', [
        'email' => 'locked@example.com',
        'password' => 'password',
        'device_name' => 'test',
    ])->assertStatus(429)->assertJsonPath('success', false);
});

test('unverified email is rejected with 403', function (): void {
    User::factory()->unverified()->create(['email' => 'new@example.com']);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'new@example.com',
        'password' => 'password',
        'device_name' => 'test',
    ])->assertStatus(403)->assertJsonPath('success', false);
});
