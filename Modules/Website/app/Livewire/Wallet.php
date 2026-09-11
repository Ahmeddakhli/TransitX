<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Wallet extends Component
{
    use WithPagination;

    public int $topupAmount = 0;

    public string $message = '';

    public string $error = '';

    public bool $loading = false;

    public function mount(): void
    {
        if (Auth::user() === null) {
            $this->redirect(route('website.login', ['locale' => app()->getLocale()]));
        }
    }

    public function render(): View
    {
        $wallet = $this->getWallet();
        $transactions = $wallet?->transactions()
            ->orderByDesc('id')
            ->paginate(10);

        return view('website::livewire.wallet', [
            'wallet' => $wallet,
            'transactions' => $transactions,
        ])->layout('website::layouts.public', ['title' => __('My Wallet')]);
    }

    /**
     * Get the current user's wallet.
     */
    public function getWallet(): ?\Modules\Finance\Models\Wallet
    {
        $user = Auth::user();
        if ($user === null) {
            return null;
        }

        $passenger = $user->passenger;
        if ($passenger === null) {
            return null;
        }

        /** @var \Modules\Finance\Models\Wallet|null */
        return \Modules\Finance\Models\Wallet::query()
            ->where('owner_type', 'passenger')
            ->where('owner_id', $passenger->id)
            ->first();
    }

    /**
     * Top up the wallet.
     */
    public function topup(): void
    {
        $this->validate(['topupAmount' => 'required|integer|min:1000|max:1000000']);
        $this->error = '';
        $this->message = '';
        $this->loading = true;

        try {
            $wallet = $this->getWallet();
            if ($wallet === null) {
                $this->error = __('Wallet not found.');

                return;
            }

            // Create a pending topup transaction (payment integration would go here)
            /** @var \Modules\Finance\Models\WalletTransaction $transaction */
            $transaction = $wallet->transactions()->create([
                'wallet_id' => $wallet->id,
                'type' => 'topup_pending',
                'amount' => $this->topupAmount,
                'balance_before' => $wallet->balance,
                'balance_after' => $wallet->balance,
                'description' => 'Pending topup via website',
            ]);

            $this->message = __('Topup initiated. Please complete payment to confirm.');

            // In dev mode, auto-confirm the topup
            if (config('app.env') === 'local' || config('app.debug')) {
                $wallet->balance += $this->topupAmount;
                $wallet->save();

                $transaction->update([
                    'type' => 'topup',
                    'balance_after' => $wallet->balance,
                    'description' => 'Topup completed (dev mode)',
                ]);

                $this->message = __('Wallet topped up successfully (dev mode).');
            }

            $this->topupAmount = 0;
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        } finally {
            $this->loading = false;
        }
    }
}
