<?php

namespace App\Support;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;

class LocalAvatarProvider implements AvatarProvider
{
    public function get(Model $record): string
    {
        $initials = str(Filament::getNameForDefaultAvatar($record))
            ->trim()
            ->explode(' ')
            ->filter()
            ->map(fn (string $part): string => mb_substr($part, 0, 1))
            ->take(2)
            ->implode('');
        $text = htmlspecialchars(mb_strtoupper($initials ?: '?'), ENT_QUOTES | ENT_XML1, 'UTF-8');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64">'
            . '<rect width="64" height="64" rx="32" fill="#623641"/>'
            . '<text x="32" y="32" dy=".35em" text-anchor="middle" fill="#ffffff" font-family="sans-serif" font-size="24">'
            . $text . '</text></svg>';

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
}
