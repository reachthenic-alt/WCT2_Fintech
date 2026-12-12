<?php

use App\Enums\TransactionType;
use App\Enums\WalletStatus;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;

test('new user registration provisions a primary active wallet', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'Wallet Owner',
        'email' => 'walletowner@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertRedirect(route('dashboard', absolute: false));

    $user = User::query()->where('email', 'walletowner@example.com')->firstOrFail();
    $wallet = $user->primaryWallet()->first();

    expect($wallet)->not->toBeNull()
        ->and($wallet->name)->toBe('Main Wallet')
        ->and($wallet->balance)->toBe('0.00')
        ->and($wallet->status)->toBe(WalletStatus::Active)
        ->and($wallet->is_primary)->toBeTrue();
});

test('authenticated user can create a secondary wallet with an initial deposit', function () {
    $user = User::factory()->create();
    Wallet::factory()->create(['user_id' => $user->id, 'balance' => '100.00', 'is_primary' => true]);

    $response = $this->actingAs($user)->post(route('wallets.store'), [
        'name' => 'Travel Vault',
        'currency' => 'USD',
        'is_primary' => false,
        'initial_deposit' => '250.00',
    ]);

    $response->assertRedirect(route('wallets.index'));

    $travelWallet = Wallet::query()
        ->where('user_id', $user->id)
        ->where('name', 'Travel Vault')
        ->firstOrFail();

    expect($travelWallet->balance)->toBe('250.00')
        ->and($travelWallet->is_primary)->toBeFalse();

    $depositTx = Transaction::query()
        ->where('wallet_id', $travelWallet->id)
        ->first();

    expect($depositTx)->not->toBeNull()
        ->and($depositTx->type)->toBe(TransactionType::Income)
        ->and($depositTx->amount)->toBe('250.00')
        ->and($depositTx->balance_after)->toBe('250.00');
});

test('user can top up their own wallet and ledger remains consistent', function () {
    $user = User::factory()->create();
    $wallet = Wallet::factory()->create(['user_id' => $user->id, 'balance' => '50.00', 'is_primary' => true]);

    $response = $this->actingAs($user)->post(route('wallets.top-up', $wallet), [
        'amount' => '125.75',
        'description' => 'Scholarship Deposit',
    ]);

    $response->assertSessionHasNoErrors();
    expect($wallet->refresh()->balance)->toBe('175.75');

    $tx = Transaction::query()->where('wallet_id', $wallet->id)->latest('id')->firstOrFail();
    expect($tx->amount)->toBe('125.75')
        ->and($tx->balance_after)->toBe('175.75')
        ->and($tx->description)->toBe('Scholarship Deposit');
});

test('user cannot top up or update another users wallet', function () {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();
    $wallet = Wallet::factory()->create(['user_id' => $owner->id, 'balance' => '500.00']);

    $this->actingAs($otherUser)
        ->post(route('wallets.top-up', $wallet), ['amount' => '100.00'])
        ->assertForbidden();

    $this->actingAs($otherUser)
        ->patch(route('wallets.update', $wallet), ['name' => 'Hijacked'])
        ->assertForbidden();

    expect($wallet->refresh()->balance)->toBe('500.00')
        ->and($wallet->name)->not->toBe('Hijacked');
});

test('invalid top up amounts are rejected', function () {
    $user = User::factory()->create();
    $wallet = Wallet::factory()->create(['user_id' => $user->id, 'balance' => '100.00']);

    $this->actingAs($user)
        ->post(route('wallets.top-up', $wallet), ['amount' => '-25.00'])
        ->assertSessionHasErrors('amount');

    $this->actingAs($user)
        ->post(route('wallets.top-up', $wallet), ['amount' => '0'])
        ->assertSessionHasErrors('amount');

    expect($wallet->refresh()->balance)->toBe('100.00');
});
