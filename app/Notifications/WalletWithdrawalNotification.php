<?php

namespace App\Notifications;

use App\Models\User;
use App\Models\WalletWithdrawal;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WalletWithdrawalNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly WalletWithdrawal $withdrawal,
        private readonly string $event,
        private readonly ?string $reason = null,
    ) {}

    public function via(object $notifiable): array
    {
        if ($notifiable instanceof User && ! $notifiable->wantsNotification('payouts')) {
            return [];
        }

        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $amount = number_format((float) $this->withdrawal->amount, 0, ',', '.').' VND';
        $code = $this->withdrawal->code;

        return match ($this->event) {
            'requested' => (new MailMessage)
                ->subject('ShopNest withdrawal request awaiting review')
                ->greeting('A seller requested a payout')
                ->line("Seller: {$this->withdrawal->user?->username} ({$this->withdrawal->user?->email})")
                ->line("Withdrawal code: {$code}")
                ->line("Amount: {$amount}")
                ->line('Bank: '.($this->withdrawal->bank_name ?? 'Not provided'))
                ->line('Account: '.($this->withdrawal->account_number ?? 'Not provided').' - '.($this->withdrawal->account_name ?? ''))
                ->line('Send the transfer, then mark the request as paid in the admin withdrawal queue.'),
            'paid' => (new MailMessage)
                ->subject('ShopNest withdrawal paid')
                ->greeting('Your withdrawal was transferred')
                ->line("Withdrawal code: {$code}")
                ->line("Amount: {$amount}")
                ->line('The money was sent to the bank account on file.'),
            'rejected' => (new MailMessage)
                ->subject('ShopNest withdrawal rejected')
                ->greeting('Your withdrawal could not be processed')
                ->line("Withdrawal code: {$code}")
                ->line("Amount: {$amount}")
                ->line('The amount is back in your wallet.')
                ->line('Reason: '.($this->reason ?? 'No reason provided.')),
            default => (new MailMessage)
                ->subject('ShopNest withdrawal update')
                ->line("Withdrawal code: {$code}"),
        };
    }

    public function toArray(object $notifiable): array
    {
        return [
            'withdrawal_id' => $this->withdrawal->withdrawal_id,
            'code' => $this->withdrawal->code,
            'status' => $this->withdrawal->status,
            'amount' => (float) $this->withdrawal->amount,
            'event' => $this->event,
            'reason' => $this->reason,
        ];
    }
}
