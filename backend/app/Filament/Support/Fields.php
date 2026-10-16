<?php
namespace App\Filament\Support;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Fields
{
    public static function name(string $name = 'name', int $length = 150): TextInput
    {
        return TextInput::make($name)->label($name === 'title' ? 'Tiêu đề' : 'Tên')->required()->maxLength($length)
            ->live(onBlur: true)->afterStateUpdated(function (?string $state, Get $get, Set $set) {
                if (blank($get('slug'))) { $set('slug', Str::slug($state ?? '')); }
            });
    }

    public static function slug(int $length = 160): TextInput
    {
        return TextInput::make('slug')->label('Đường dẫn')->helperText('Tự gợi ý từ tên. Ví dụ: son-do-gach; dùng chữ không dấu và dấu gạch ngang.')->required()->maxLength($length)
            ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->unique(ignoreRecord: true);
    }

    public static function money(string $name, string $label): TextInput
    {
        return TextInput::make($name)->label($label)->numeric()->rules(['integer'])->minValue(0)
            ->maxValue(999999999999)->suffix('₫');
    }

    public static function image(string $name, string $label, string $directory): FileUpload
    {
        return FileUpload::make($name)->label($label)->disk('s3')->directory($directory)->visibility('private')
            ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'])
            ->maxSize(5120)->maxFiles(1)
            ->saveUploadedFileUsing(fn(\Livewire\Features\SupportFileUploads\TemporaryUploadedFile $file)=>app(\App\Services\StorefrontImage::class)->store($file,$directory))
            ->getUploadedFileUsing(function (string $file): ?array {
                $disk = Storage::disk('s3');
                if (!$disk->exists($file)) { return null; }
                return ['name' => basename($file), 'size' => $disk->size($file), 'type' => $disk->mimeType($file),
                    'url' => route('admin.media', ['path' => $file])];
            });
    }
}

