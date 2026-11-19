<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CustomerPasswordChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public array $backoff = [30, 120];

    public function __construct()
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Mật khẩu tài khoản Mya đã được cập nhật')
            ->line('Mật khẩu đăng nhập Mya của bạn vừa được cập nhật.')
            ->line('Nếu bạn không thực hiện thay đổi này, hãy đặt lại mật khẩu và liên hệ với shop.');
    }
}
