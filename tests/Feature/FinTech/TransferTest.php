<?php

use App\Enums\TransactionType;
use App\Enums\WalletStatus;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Wallet;

test('successful simulated transfer atomically updates both wallets and creates paired ledger transactions', function () {
    $sender = User::factory()->create(['name' => 'Sender User']);
    $receiver = User::factory()->create(['name' => 'Receiver User']);

    $senderWallet = Wallet::factory()->create(['user_id' => $sender->id, 'balance' => '500.00', 'is_primary' => true]);
    $receiverWallet = Wallet::factory()->create(['user_id' => $receiver->id, 'balance' => '100.00', 'is_primary' => true]);

    $response = $this->actingAs($sender)->post(route('transfers.store'), [
        'sender_wallet_id' => $senderWallet->id,
        'recipient_email' => $receiver->email,
        'amount' => '150.25',
        'note' => 'Group project dinner split',
    ]);

    $response->assertRedirect(route('transfers.index'));
    $response->assertSessionHasNoErrors();

    expect($senderWallet->refresh()->balance)->toBe('349.75')
        ->and($receiverWallet->refresh()->balance)->toBe('250.25');

    $transfer = Transfer::query()->first();
    expect($transfer)->not->toBeNull()
        ->and($transfer->sender_user_id)->toBe($sender->id)
        ->and($transfer->receiver_user_id)->toBe($receiver->id)
        ->and($transfer->amount)->toBe('150.25')
        ->and($transfer->reference)->toStartWith('TRF-');

    $outTx = Transaction::query()
        ->where('transfer_id', $transfer->id)
        ->where('user_id', $sender->id)
        ->firstOrFail();

    $inTx = Transaction::query()
        ->where('transfer_id', $transfer->id)
        ->where('user_id', $receiver->id)
        ->firstOrFail();

    expect($outTx->type)->toBe(TransactionType::TransferOut)
        ->and($outTx->amount)->toBe('150.25')
        ->and($outTx->balance_after)->toBe('349.75')
        ->and($inTx->type)->toBe(TransactionType::TransferIn)
        ->and($inTx->amount)->toBe('150.25')
        ->and($inTx->balance_after)->toBe('250.25');

    // Transfer ledger entries cannot be mutated directly
    $this->actingAs($sender)->delete(route('transactions.destroy', $outTx))->assertForbidden();
});

test('self-transfer is rejected and does not modify wallet balance', function () {
    $user = User::factory()->create();
    $wallet = Wallet::factory()->create(['user_id' => $user->id, 'balance' => '300.00', 'is_primary' => true]);

    $this->actingAs($user)->post(route('transfers.store'), [
        'sender_wallet_id' => $wallet->id,
        'recipient_email' => $user->email,
        'amount' => '50.00',
    ])->assertSessionHasErrors('recipient_email');

    expect($wallet->refresh()->balance)->toBe('300.00')
        ->and(Transfer::query()->count())->toBe(0);
});

test('transfer with insufficient balance is rejected without partial mutation', function () {
    $sender = User::factory()->create();
    $receiver = User::factory()->create();

    $senderWallet = Wallet::factory()->create(['user_id' => $sender->id, 'balance' => '75.00', 'is_primary' => true]);
    $receiverWallet = Wallet::factory()->create(['user_id' => $receiver->id, 'balance' => '200.00', 'is_primary' => true]);

    $this->actingAs($sender)->post(route('transfers.store'), [
        'sender_wallet_id' => $senderWallet->id,
        'recipient_email' => $receiver->email,
        'amount' => '75.01',
    ])->assertSessionHasErrors('amount');

    expect($senderWallet->refresh()->balance)->toBe('75.00')
        ->and($receiverWallet->refresh()->balance)->toBe('200.00')
        ->and(Transfer::query()->count())->toBe(0)
        ->and(Transaction::query()->count())->toBe(0);
});

test('transfer with invalid or negative amount is rejected', function () {
    $sender = User::factory()->create();
    $receiver = User::factory()->create();

    $senderWallet = Wallet::factory()->create(['user_id' => $sender->id, 'balance' => '300.00', 'is_primary' => true]);
    Wallet::factory()->create(['user_id' => $receiver->id, 'balance' => '100.00', 'is_primary' => true]);

    $this->actingAs($sender)->post(route('transfers.store'), [
        'sender_wallet_id' => $senderWallet->id,
        'recipient_email' => $receiver->email,
        'amount' => '-20.00',
    ])->assertSessionHasErrors('amount');

    $this->actingAs($sender)->post(route('transfers.store'), [
        'sender_wallet_id' => $senderWallet->id,
        'recipient_email' => $receiver->email,
        'amount' => '0.00',
    ])->assertSessionHasErrors('amount');

    expect($senderWallet->refresh()->balance)->toBe('300.00')
        ->and(Transfer::query()->count())->toBe(0);
});

test('user cannot execute a transfer from another users wallet', function () {
    $attacker = User::factory()->create();
    $victim = User::factory()->create();
    $recipient = User::factory()->create();

    $victimWallet = Wallet::factory()->create(['user_id' => $victim->id, 'balance' => '900.00', 'is_primary' => true]);
    $recipientWallet = Wallet::factory()->create(['user_id' => $recipient->id, 'balance' => '50.00', 'is_primary' => true]);

    $this->actingAs($attacker)->post(route('transfers.store'), [
        'sender_wallet_id' => $victimWallet->id,
        'recipient_email' => $recipient->email,
        'amount' => '100.00',
    ])->assertForbidden();

    expect($victimWallet->refresh()->balance)->toBe('900.00')
        ->and($recipientWallet->refresh()->balance)->toBe('50.00')
        ->and(Transfer::query()->count())->toBe(0);
});

test('transfer fails atomically when recipient has no active wallet', function () {
    $sender = User::factory()->create();
    $receiver = User::factory()->create();

    $senderWallet = Wallet::factory()->create(['user_id' => $sender->id, 'balance' => '400.00', 'is_primary' => true]);
    $frozenWallet = Wallet::factory()->frozen()->create(['user_id' => $receiver->id, 'balance' => '50.00', 'is_primary' => true]);

    $this->actingAs($sender)->post(route('transfers.store'), [
        'sender_wallet_id' => $senderWallet->id,
        'recipient_email' => $receiver->email,
        'amount' => '50.00',
    ])->assertSessionHasErrors('amount');

    expect($senderWallet->refresh()->balance)->toBe('400.00')
        ->and($frozenWallet->refresh()->balance)->toBe('50.00')
        ->and($frozenWallet->status)->toBe(WalletStatus::Frozen)
        ->and(Transfer::query()->count())->toBe(0)
        ->and(Transaction::query()->count())->toBe(0);
});

test('cross-currency transfer is rejected without modifying wallet balances', function () {
    $sender = User::factory()->create();
    $receiver = User::factory()->create();

    $eurWallet = Wallet::factory()->create([
        'user_id' => $sender->id,
        'currency' => 'EUR',
        'balance' => '500.00',
        'is_primary' => true,
    ]);
    $usdWallet = Wallet::factory()->create([
        'user_id' => $receiver->id,
        'currency' => 'USD',
        'balance' => '100.00',
        'is_primary' => true,
    ]);

    $this->actingAs($sender)->post(route('transfers.store'), [
        'sender_wallet_id' => $eurWallet->id,
        'recipient_email' => $receiver->email,
        'amount' => '50.00',
    ])->assertSessionHasErrors('amount');

    expect($eurWallet->refresh()->balance)->toBe('500.00')
        ->and($usdWallet->refresh()->balance)->toBe('100.00')
        ->and(Transfer::query()->count())->toBe(0);
});
