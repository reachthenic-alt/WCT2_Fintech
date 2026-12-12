<?php

namespace App\Http\Controllers;

use App\Exceptions\WalletException;
use App\Http\Requests\Transfer\StoreTransferRequest;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Wallet;
use App\Services\TransferService;
use App\Services\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TransferController extends Controller
{
    public function index(Request $request, WalletService $walletService): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $walletService->ensurePrimaryWallet($user);

        $transfers = Transfer::query()
            ->where(function ($query) use ($user): void {
                $query->where('sender_user_id', $user->id)
                    ->orWhere('receiver_user_id', $user->id);
            })
            ->with([
                'sender:id,name,email',
                'receiver:id,name,email',
                'senderWallet:id,name,currency',
                'receiverWallet:id,name,currency',
            ])
            ->orderByDesc('executed_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $transfers->through(fn (Transfer $transfer): array => [
            'id' => $transfer->id,
            'reference' => $transfer->reference,
            'amount' => $transfer->amount,
            'note' => $transfer->note,
            'status' => $transfer->status->value,
            'status_label' => $transfer->status->label(),
            'direction' => $transfer->sender_user_id === $user->id ? 'sent' : 'received',
            'executed_at' => $transfer->executed_at->format('M d, Y H:i'),
            'sender' => $transfer->sender !== null ? [
                'id' => $transfer->sender->id,
                'name' => $transfer->sender->name,
                'email' => $transfer->sender->email,
            ] : null,
            'receiver' => $transfer->receiver !== null ? [
                'id' => $transfer->receiver->id,
                'name' => $transfer->receiver->name,
                'email' => $transfer->receiver->email,
            ] : null,
            'sender_wallet' => $transfer->senderWallet?->name,
            'receiver_wallet' => $transfer->receiverWallet?->name,
        ]);

        // Provide quick-pick directory of other demo/registered users (id, name, email only).
        $recipients = User::query()
            ->whereKeyNot($user->id)
            ->whereHas('wallets', fn ($query) => $query->active())
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'email'])
            ->map(fn (User $u): array => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
            ])
            ->values()
            ->all();

        return Inertia::render('Transfers/Index', [
            'transfers' => $transfers,
            'wallets' => $user->wallets()->active()->orderByDesc('is_primary')->orderBy('id')->get(['id', 'name', 'currency', 'balance', 'is_primary'])->map(fn (Wallet $w): array => [
                'id' => $w->id,
                'name' => $w->name,
                'currency' => $w->currency,
                'balance' => $w->balance,
                'is_primary' => $w->is_primary,
            ])->values()->all(),
            'recipients' => $recipients,
        ]);
    }

    public function store(StoreTransferRequest $request, TransferService $transferService): RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        /** @var array{sender_wallet_id: int, recipient_email: string, amount: string, note?: string|null} $validated */
        $validated = $request->validated();

        $senderWallet = Wallet::query()->findOrFail($validated['sender_wallet_id']);
        Gate::authorize('update', $senderWallet);

        $receiver = User::query()->where('email', $validated['recipient_email'])->firstOrFail();

        try {
            $transfer = $transferService->execute(
                $user,
                $senderWallet,
                $receiver,
                $validated['amount'],
                $validated['note'] ?? null,
            );
        } catch (WalletException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            $field = $user->id === $receiver->id ? 'recipient_email' : 'amount';

            return back()->withErrors([$field => $e->getMessage()]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Transferred \${$transfer->amount} to {$receiver->name} ({$transfer->reference}).",
        ]);

        return to_route('transfers.index');
    }
}
