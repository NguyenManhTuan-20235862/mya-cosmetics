<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\AccountService;
use Filament\Schemas\Components\Component;
use Illuminate\Database\Eloquent\Model;

class EditProfile extends \Filament\Auth\Pages\EditProfile
{
    protected function getNameFormComponent(): Component
    {
        return parent::getNameFormComponent()->disabled()->dehydrated(false)
            ->helperText('Tên được quản lý tại Hệ thống → Tài khoản quản trị. Nếu không có quyền, liên hệ chủ shop.');
    }

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()->disabled()->dehydrated(false)
            ->helperText('Email được quản lý tại Hệ thống → Tài khoản quản trị. Nếu không có quyền, liên hệ chủ shop.');
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()->minLength(12)->maxLength(72)
            ->helperText('Tối thiểu 12 ký tự, tối đa 72 byte. Để trống nếu không đổi mật khẩu.')
            ->rule(fn () => function ($attribute, $value, $fail) {
                if (is_string($value) && strlen($value) > 72) { $fail('Mật khẩu quá dài.'); }
            });
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (!isset($data['password'])) { return $record; }
        $user = app(AccountService::class)->changeOwnPasswordHash(auth()->user(),
            (string) ($this->data['currentPassword'] ?? ''), $data['password']);
        \Illuminate\Support\Facades\Auth::guard('web')->setUser($user);
        return $user;
    }
}
