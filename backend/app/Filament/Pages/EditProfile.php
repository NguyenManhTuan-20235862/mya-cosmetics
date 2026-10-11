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
        return parent::getNameFormComponent()->disabled()->dehydrated(false);
    }

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()->disabled()->dehydrated(false);
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()->minLength(12)->maxLength(72)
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
