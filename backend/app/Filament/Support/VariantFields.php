<?php
namespace App\Filament\Support;

use Filament\Forms\Components as F;

class VariantFields
{
    public static function schema(): array
    {
        return [
            F\TextInput::make('sku')->label('SKU')->required()->maxLength(80)
                ->unique('product_variants', 'sku', ignoreRecord: true),
            F\TextInput::make('name')->label('Tên phiên bản')->required()->maxLength(150)->default('Mặc định'),
            F\TextInput::make('barcode')->label('Mã vạch')->maxLength(50),
            Fields::money('price', 'Giá bán')->required(),
            Fields::money('compare_price', 'Giá trước giảm')->gte('price'),
            Fields::money('cost_price', 'Giá vốn')->visible(fn () => auth()->user()?->isAdmin() ?? false)
                ->dehydrated(fn () => auth()->user()?->isAdmin() ?? false),
            F\TextInput::make('weight_gram')->label('Khối lượng (g)')->integer()->minValue(0)->maxValue(2147483647),
            F\KeyValue::make('option_values')->label('Thuộc tính phiên bản')->default([])->columnSpanFull(),
            F\Toggle::make('is_active')->label('Đang hoạt động')->default(true),
        ];
    }
}

