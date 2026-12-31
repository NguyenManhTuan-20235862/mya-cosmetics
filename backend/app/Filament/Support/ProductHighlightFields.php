<?php

namespace App\Filament\Support;

use Filament\Forms\Components\{KeyValue, TextInput, Toggle};
use Filament\Schemas\Components\Section;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

final class ProductHighlightFields
{
    private const FIELDS = [
        'finish' => 'Hiệu ứng',
        'coverage' => 'Độ che phủ',
        'volume' => 'Dung tích',
    ];

    private const BADGES = [
        'limited_edition' => 'Phiên bản giới hạn',
        'online_only' => 'Chỉ bán online',
    ];

    public static function section(): Section
    {
        return Section::make('Điểm nổi bật')
            ->description('Chỉ điền các điểm phù hợp. Nếu để trống dung tích, website có thể dùng quy cách của phiên bản đang chọn.')
            ->schema([
                ...array_map(
                    fn (string $key, string $label) => TextInput::make('product_highlights.'.$key)->label($label),
                    array_keys(self::FIELDS),
                    array_values(self::FIELDS),
                ),
                ...array_map(
                    fn (string $key, string $label) => Toggle::make('product_highlights.'.$key)
                        ->label($label)->default(false)->hiddenOn('view'),
                    array_keys(self::BADGES),
                    array_values(self::BADGES),
                ),
            ])
            ->columns(['md' => 3])
            ->columnSpanFull();
    }

    public static function additionalAttributes(): KeyValue
    {
        return KeyValue::make('attributes')->label('Thông số bổ sung')->default([])
            ->helperText('Dùng mục Điểm nổi bật để nhập hiệu ứng, độ che phủ, dung tích và bật nhãn sản phẩm.');
    }

    public static function fill(array $data): array
    {
        $attributes = $data['attributes'] ?? [];
        $data['product_highlights'] = array_map(
            fn ($value) => is_string($value) || is_numeric($value) ? (string) $value : null,
            Arr::only($attributes, array_keys(self::FIELDS)),
        );
        foreach (array_keys(self::BADGES) as $key) {
            $data['product_highlights'][$key] = ($attributes[$key] ?? null) === true;
        }
        $data['attributes'] = Arr::except($attributes, array_keys(self::FIELDS + self::BADGES));

        return $data;
    }

    public static function merge(array $data, array $original = []): array
    {
        $attributes = $data['attributes'] ?? [];
        if (array_intersect_key($attributes, self::FIELDS + self::BADGES) !== []) {
            throw ValidationException::withMessages([
                'data.attributes' => 'Nhập hiệu ứng, độ che phủ, dung tích và bật nhãn sản phẩm trong mục Điểm nổi bật.',
            ]);
        }

        foreach (array_keys(self::BADGES) as $key) {
            if (($data['product_highlights'][$key] ?? false) === true) {
                $attributes[$key] = true;
            }
        }

        foreach (array_keys(self::FIELDS) as $key) {
            $value = trim((string) ($data['product_highlights'][$key] ?? ''));
            $previous = $original[$key] ?? null;

            if ($value !== '') {
                $attributes[$key] = is_numeric($previous) && (string) $previous === $value ? $previous : $value;
            } elseif (array_key_exists($key, $original) && !is_string($previous) && !is_numeric($previous)) {
                // Preserve legacy data that a text field cannot show.
                $attributes[$key] = $previous;
            }
        }

        $data['attributes'] = $attributes;
        unset($data['product_highlights']);

        return $data;
    }
}
