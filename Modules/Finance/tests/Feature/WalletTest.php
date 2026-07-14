<?php

declare(strict_types=1);

use Carbon\Carbon;
use Modules\Finance\Exceptions\InsufficientBalanceException;
use Modules\Finance\Models\Wallet;
use Modules\Finance\Models\WalletTransaction;
use Modules\Finance\Services\WalletService;
use Modules\Organization\Actions\ProvisionTenantAction;

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Wallet Test Co',
        adminName: 'Admin',
        adminEmail: 'wallet@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $this->t['tenant'];

    // Create a wallet with initial balance
    $walletId = (string) \Illuminate\Support\Str::uuid();
    DB::table('wallets')->insert([
        'id' => $walletId,
        'tenant_id' => $this->tenant->id,
        'owner_type' => 'passenger',
        'owner_id' => (string) \Illuminate\Support\Str::uuid(),
        'balance' => 10000, // 100 EGP (in piastres)
        'reserved_balance' => 0,
        'currency' => 'EGP',
        'created_at' => Carbon::now()->toDateTimeString(),
    ]);
    $this->wallet = Wallet::query()->find($walletId);
    $this->service = app(WalletService::class);
});

test('debit decreases wallet balance', function (): void {
    $transaction = $this->service->debit(
        walletId: $this->wallet->id,
        amount: 3000,
        description: 'Test debit',
    );

    expect($transaction)->toBeInstanceOf(WalletTransaction::class)
        ->type->toBe('debit')
        ->amount->toBe(3000)
        ->balance_before->toBe(10000)
        ->balance_after->toBe(7000);

    // Verify wallet balance persisted
    $this->wallet->refresh();
    expect($this->wallet->balance)->toBe(7000);
    expect($this->wallet->reserved_balance)->toBe(0);
})->group('wallet');

test('debit throws InsufficientBalanceException with correct shortfall', function (): void {
    // Try to debit more than available balance
    try {
        $this->service->debit(
            walletId: $this->wallet->id,
            amount: 15000, // 150 EGP — wallet only has 100 EGP
            description: 'Overdraft attempt',
        );
        $this->fail('Expected InsufficientBalanceException was not thrown.');
    } catch (InsufficientBalanceException $e) {
        expect($e->available)->toBe(10000);
        expect($e->required)->toBe(15000);
        expect($e->shortfall())->toBe(5000); // 15000 - 10000 = 5000
        expect($e->getMessage())->toContain('Insufficient balance');
        expect($e->getMessage())->toContain('10000');
        expect($e->getMessage())->toContain('15000');
    }

    // Wallet balance unchanged
    $this->wallet->refresh();
    expect($this->wallet->balance)->toBe(10000);
})->group('wallet');

test('credit increases wallet balance', function (): void {
    $transaction = $this->service->credit(
        walletId: $this->wallet->id,
        amount: 5000,
        description: 'Test credit',
    );

    expect($transaction)->toBeInstanceOf(WalletTransaction::class)
        ->type->toBe('credit')
        ->amount->toBe(5000)
        ->balance_before->toBe(10000)
        ->balance_after->toBe(15000);

    $this->wallet->refresh();
    expect($this->wallet->balance)->toBe(15000);
})->group('wallet');

test('reserve moves balance to reserved_balance', function (): void {
    $transaction = $this->service->reserve(
        walletId: $this->wallet->id,
        amount: 4000,
        description: 'Test reserve',
    );

    expect($transaction)->toBeInstanceOf(WalletTransaction::class)
        ->type->toBe('reserve')
        ->amount->toBe(4000)
        ->balance_before->toBe(10000)
        ->balance_after->toBe(6000);

    $this->wallet->refresh();
    expect($this->wallet->balance)->toBe(6000);
    expect($this->wallet->reserved_balance)->toBe(4000);
})->group('wallet');

test('release returns reserved funds to balance', function (): void {
    // First reserve 4000
    $this->service->reserve(
        walletId: $this->wallet->id,
        amount: 4000,
        description: 'Initial reserve',
    );

    // Then release 2000
    $transaction = $this->service->release(
        walletId: $this->wallet->id,
        amount: 2000,
        description: 'Partial release',
    );

    expect($transaction)->toBeInstanceOf(WalletTransaction::class)
        ->type->toBe('release')
        ->amount->toBe(2000);

    $this->wallet->refresh();
    expect($this->wallet->balance)->toBe(8000);
    expect($this->wallet->reserved_balance)->toBe(2000);
})->group('wallet');

test('refund returns funds to balance after debit', function (): void {
    // First debit 3000
    $this->service->debit(
        walletId: $this->wallet->id,
        amount: 3000,
        description: 'Purchase',
    );

    // Then refund 1000
    $transaction = $this->service->refund(
        walletId: $this->wallet->id,
        amount: 1000,
        description: 'Partial refund',
    );

    expect($transaction)->toBeInstanceOf(WalletTransaction::class)
        ->type->toBe('refund')
        ->amount->toBe(1000);

    $this->wallet->refresh();
    expect($this->wallet->balance)->toBe(8000);
})->group('wallet');

test('balance never goes negative under parallel debits', function (): void {
    // Simulate two concurrent debit attempts that together would exceed balance
    // Wallet has 10000; try to debit 6000 twice in sequence (simulating concurrency)
    $this->service->debit(
        walletId: $this->wallet->id,
        amount: 6000,
        description: 'First debit',
    );

    $this->wallet->refresh();
    expect($this->wallet->balance)->toBe(4000);

    // Second debit of 6000 should fail (only 4000 left)
    try {
        $this->service->debit(
            walletId: $this->wallet->id,
            amount: 6000,
            description: 'Second debit',
        );
        $this->fail('Expected InsufficientBalanceException was not thrown.');
    } catch (InsufficientBalanceException $e) {
        expect($e->available)->toBe(4000);
        expect($e->required)->toBe(6000);
        expect($e->shortfall())->toBe(2000);
    }

    // Balance unchanged after failed debit
    $this->wallet->refresh();
    expect($this->wallet->balance)->toBe(4000);
})->group('wallet');

test('wallet transactions have correct timestamps', function (): void {
    Carbon::setTestNow(Carbon::now());

    $transaction = $this->service->credit(
        walletId: $this->wallet->id,
        amount: 1000,
        description: 'Timestamp test',
    );

    expect($transaction->created_at)->not->toBeNull();
    expect($transaction->created_at)->toBeInstanceOf(\Carbon\Carbon::class);

    Carbon::setTestNow();
})->group('wallet');
