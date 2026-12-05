<?php

namespace App\Notifications;

use App\Models\SellerEarning;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SellerEarningNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly SellerEarning $earning) {}

    public function via(object $notifiable): array
    {
        if ($notifiable instanceof User && ! $notifiable->wantsNotification('earnings')) {
            return [];
        }

        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $orderNumber = $this->earning->metadata['order_number'] ?? ('#'.$this->earning->order_id);

        return (new MailMessage)
            ->subject('ShopNest earnings credited')
            ->greeting('Your order earnings are in your wallet')
            ->line("Order: {$orderNumber}")
            ->line('Gross: '.number_format((float) $this->earning->gross_amount, 0, ',', '.').' VND')
            ->line('Platform commission: '.number_format((float) $this->earning->commission_amount, 0, ',', '.').' VND')
            ->line('Net credited: '.number_format((float) $this->earning->net_amount, 0, ',', '.').' VND')
            ->line('You can request a bank transfer from your ShopNest wallet.');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'earning_id' => $this->earning->earning_id,
            'order_id' => $this->earning->order_id,
            'net_amount' => (float) $this->earning->net_amount,
            'commission_amount' => (float) $this->earning->commission_amount,
        ];
    }
}
