<?php

namespace App\Jobs;

use App\Filament\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class SendNewWebsiteOrderEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 45;
    public array $backoff = [30, 120];

    public function __construct(public string $orderId) {}

    public function handle(): void
    {
        $recipient = config('order-notifications.shop_email');
        if (! $recipient) {
            return;
        }

        $key = 'shop:new-website-order-email:' . $this->orderId;
        Cache::lock($key . ':lock', 90)->block(5, function () use ($key, $recipient): void {
            if (Cache::has($key)) {
                return;
            }

            $order = Order::query()->select(['id', 'order_code'])->findOrFail($this->orderId);
            $url = OrderResource::getUrl('view', ['record' => $order->id], panel: 'admin');
            $subject = 'Đơn mới từ website: ' . $order->order_code;
            $body = "Shop đã nhận yêu cầu đặt hàng {$order->order_code}.\n\nXem đơn trong trang quản trị: {$url}";

            $sent = Mail::raw($body, function (Message $message) use ($recipient, $subject): void {
                $message->to($recipient)->subject($subject);
            });

            if ($sent === null) {
                throw new RuntimeException('The new order email was not sent.');
            }

            Cache::put($key, true, now()->addDays(30));
        });
    }
}
