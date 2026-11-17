<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VerifyCustomerEmail extends Notification implements ShouldQueue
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
        $minutes = (int) config('auth.verification.expire', 60);

        return (new MailMessage)
            ->subject('Xác minh email tài khoản '.config('app.name'))
            ->greeting('Xin chào '.$notifiable->name.',')
            ->line('Cảm ơn bạn đã tạo tài khoản. Hãy bấm nút bên dưới để xác minh địa chỉ email này.')
            ->action('Xác minh email', self::url($notifiable))
            ->line("Liên kết có hiệu lực trong {$minutes} phút.")
            ->line('Nếu bạn không tạo tài khoản, hãy bỏ qua email này.')
            ->salutation('Trân trọng,'."\n".config('app.name'));
    }

    public static function url(User $user, ?int $expires = null): string
    {
        $expires ??= now()->addMinutes((int) config('auth.verification.expire', 60))->getTimestamp();
        $hash = sha1($user->getEmailForVerification());
        $query = http_build_query([
            'id' => (string) $user->getKey(),
            'hash' => $hash,
            'expires' => $expires,
            'signature' => self::signature((string) $user->getKey(), $hash, $expires),
        ]);

        return rtrim((string) config('app.frontend_url'), '/').'/tai-khoan/xac-minh-email?'.$query;
    }

    public static function signature(string $id, string $hash, int $expires): string
    {
        return hash_hmac('sha256', "verify-email|$id|$hash|$expires", (string) config('app.key'));
    }
}
