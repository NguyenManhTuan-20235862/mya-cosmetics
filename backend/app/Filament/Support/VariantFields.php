<?php
namespace App\Filament\Support;

use Filament\Forms\Components as F;

class VariantFields
{
    public static function schema(): array
    {
        if (\App\Services\StoreOwnedWrites::enabled()) return [Fields::money('compare_price', 'Giá gạch trên website')];
        return [
            F\TextInput::make('sku')->label('Mã hàng (SKU)')->helperText('Mỗi màu/phiên bản có mã riêng, ví dụ SON-DO-01.')->required()->maxLength(80)
                ->unique('product_variants', 'sku', ignoreRecord: true),
            F\TextInput::make('name')->label('Màu / phiên bản')->helperText('Ví dụ: Đỏ gạch. Nếu sản phẩm chỉ có một loại, giữ “Mặc định”.')->required()->maxLength(150)->default('Mặc định'),
            Fields::money('price', 'Giá bán')->required(),
            Fields::money('compare_price', 'Giá trước giảm')->gte('price'),
            \Filament\Schemas\Components\Section::make('Thông tin thêm của phiên bản')->collapsible()->collapsed()->schema([
            F\TextInput::make('barcode')->label('Mã vạch')->maxLength(50),
            Fields::money('cost_price', 'Giá vốn')->visible(fn () => auth()->user()?->isAdmin() ?? false)
                ->dehydrated(fn () => auth()->user()?->isAdmin() ?? false),
            F\TextInput::make('weight_gram')->label('Khối lượng (g)')->integer()->minValue(0)->maxValue(2147483647),
            F\KeyValue::make('option_values')->label('Thuộc tính phiên bản')->helperText('Ví dụ: Màu = Đỏ gạch; Dung tích = 5 ml. Có thể để trống.')->default([])->columnSpanFull(),
            ])->columns(2)->columnSpanFull(),
            F\Toggle::make('is_active')->label('Cho phép bán phiên bản này')->default(true),
        ];
    }
}

