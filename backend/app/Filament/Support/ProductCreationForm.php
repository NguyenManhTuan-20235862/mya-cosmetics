<?php

namespace App\Filament\Support;

use App\Models\{Brand, Category};
use Filament\Actions\Action;
use Filament\Forms\Components as F;
use Filament\Schemas\Components as S;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Forms\Components\Repeater\TableColumn;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ProductCreationForm
{
    public static function schema(): array
    {
        return [S\Grid::make(['lg' => 12])->schema([
            S\Group::make([
                S\Section::make('Thông tin sản phẩm')->schema([
                    Fields::name(length: 255)->label('Tên sản phẩm')->placeholder('Nhập tên sản phẩm'),
                    F\Textarea::make('short_desc')->label('Mô tả ngắn')->rows(2)->maxLength(500),
                ]),
                S\Section::make('Ảnh sản phẩm')->description('Kéo thả nhiều ảnh. Ảnh đầu tiên là ảnh chính; kéo để đổi thứ tự.')->schema([
                    F\FileUpload::make('images')->hiddenLabel()->image()->multiple()->reorderable()->appendFiles()
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'])
                        ->maxSize(5120)->maxFiles(20)->storeFiles(false)->live()->panelLayout('grid')
                        ->helperText('Tối đa 20 ảnh, mỗi ảnh 5 MB. Có thể gán ảnh cho từng phiên bản bên dưới.'),
                ]),
                S\Section::make('Ảnh swatch / khi sử dụng')->description('Không bắt buộc. Ảnh này hiện riêng cạnh thông tin sản phẩm, không thay ảnh chính.')->schema([
                    F\FileUpload::make('usage_image')->label('Ảnh trải nghiệm')->image()->multiple()->maxFiles(1)->storeFiles(false)
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'])->maxSize(5120),
                    F\TextInput::make('usage_image_alt')->label('Mô tả ảnh và màu được minh họa')->maxLength(255),
                ])->collapsible()->collapsed(),
                S\Section::make('Phiên bản, giá và tồn kho')->description('Mỗi màu hoặc quy cách là một dòng. Giá tính bằng đồng. Bỏ trống SKU để tự tạo khi lưu.')->schema([
                    S\Actions::make([
                        Action::make('applyPrices')->label('Áp dụng giá cho tất cả')->icon('heroicon-o-currency-dollar')->color('gray')
                            ->schema([Fields::money('price', 'Giá bán')->required(), Fields::money('compare_price', 'Giá trước giảm')->gte('price')])
                            ->action(function (array $data, $livewire): void {
                                foreach ($livewire->data['variants'] as &$row) {
                                    $row['price'] = $data['price'];
                                    $row['compare_price'] = $data['compare_price'] ?? null;
                                }
                            }),
                    ]),
                    F\Repeater::make('variants')->hiddenLabel()->defaultItems(1)->maxItems(50)->reorderable(false)
                        ->addActionLabel('Thêm phiên bản')->table([
                            TableColumn::make('Màu / quy cách và ảnh')->width('210px'),
                            TableColumn::make('SKU')->width('150px'), TableColumn::make('Giá bán')->width('130px'),
                            TableColumn::make('Giá trước giảm')->width('130px'),
                        ])->schema([
                            S\Group::make([
                                F\TextInput::make('name')->label('Màu / quy cách')->hiddenLabel()->default('Mặc định')->maxLength(150),
                                F\Select::make('image_ref')->label('Ảnh phiên bản')->hiddenLabel()->placeholder('Ảnh chung')->options(function (Get $get): array {
                                    $options = [];
                                    foreach (array_values($get('../../images') ?? []) as $index => $file) {
                                        if ($file instanceof TemporaryUploadedFile) {
                                            $options[$file->getFilename()] = 'Ảnh '.($index + 1).' · '.$file->getClientOriginalName();
                                        }
                                    }
                                    return $options;
                                }),
                            ])->extraAttributes(['class' => 'product-create-variant-identity']),
                            F\TextInput::make('sku')->label('SKU')->placeholder('Tự tạo khi lưu')->maxLength(80),
                            Fields::money('price', 'Giá bán')->suffix(null),
                            Fields::money('compare_price', 'Giá trước giảm')->suffix(null)->gte('price'),
                            F\Hidden::make('details')->default(['receive_stock' => false]),
                            F\Hidden::make('is_active')->default(true),
                        ])->extraItemActions([
                            Action::make('details')->label('Nhập kho / thông tin thêm')->icon('heroicon-o-archive-box')
                                ->modalHeading('Nhập kho và thông tin phiên bản')->modalSubmitActionLabel('Áp dụng vào phiên bản')
                                ->tooltip(function (array $arguments, F\Repeater $component): string {
                                    $details = $component->getState()[$arguments['item']]['details'] ?? [];
                                    return ($details['receive_stock'] ?? false) ? 'Sẽ nhập '.($details['quantity'] ?? '?').' sản phẩm · '.($details['batch_code'] ?? '') : 'Nhập kho / thông tin thêm';
                                })
                                ->fillForm(fn (array $arguments, F\Repeater $component): array => $component->getState()[$arguments['item']]['details'] ?? [])
                                ->schema(self::variantDetails())->action(function (array $data, array $arguments, F\Repeater $component): void {
                                    $rows = $component->getState();
                                    $rows[$arguments['item']]['details'] = $data;
                                    $component->state($rows);
                                }),
                            Action::make('duplicate')->label('Nhân bản phiên bản')->icon('heroicon-o-document-duplicate')
                                ->action(function (array $arguments, F\Repeater $component): void {
                                    $rows = $component->getState();
                                    $copy = $rows[$arguments['item']];
                                    $copy['sku'] = null;
                                    $copy['details'] = array_replace($copy['details'] ?? [], ['receive_stock' => false, 'batch_code' => null, 'quantity' => null]);
                                    $rows[(string) Str::uuid()] = $copy;
                                    $component->state($rows);
                                }),
                        ]),
                ])->extraAttributes(['class' => 'product-create-variants']),
                S\Section::make('Nội dung chi tiết')->schema([
                    S\Tabs::make('product-content')->tabs([
                        S\Tabs\Tab::make('Mô tả')->schema([F\Textarea::make('description')->hiddenLabel()->rows(8)]),
                        S\Tabs\Tab::make('Cách sử dụng')->schema([F\Textarea::make('how_to_use')->hiddenLabel()->rows(8)]),
                        S\Tabs\Tab::make('Thành phần')->schema([F\Textarea::make('ingredients_raw')->hiddenLabel()->rows(8)]),
                    ]),
                ]),
                ProductHighlightFields::section(),
                S\Section::make('Thông tin bổ sung')->collapsible()->collapsed()->schema([
                    Fields::slug(280)->required(false),
                    ProductHighlightFields::additionalAttributes(),
                    F\TextInput::make('cosmetic_reg_no')->label('Số công bố')->maxLength(100),
                ]),
            ])->columnSpan(['lg' => 9]),
            S\Group::make([
                S\Section::make('Xuất bản')->schema([
                    F\Radio::make('is_active')->hiddenLabel()->options([0 => 'Bản nháp', 1 => 'Hiển thị trên website'])->default(1)->required()->live(),
                    F\Toggle::make('is_featured')->label('Sản phẩm nổi bật')->default(false),
                ]),
                S\Section::make('Phân loại')->schema([
                    F\Select::make('brand_id')->label('Thương hiệu')->options(fn () => Brand::where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                        ->searchable()->required(fn (Get $get) => (bool) $get('is_active')),
                    F\Select::make('category_id')->label('Danh mục')->options(fn () => Category::visibleOnStorefront()->with('parent')->orderBy('sort_order')->get()->mapWithKeys(fn ($category) => [$category->id => $category->pathLabel()]))
                        ->searchable()->required(fn (Get $get) => (bool) $get('is_active')),
                    F\TextInput::make('origin_country')->label('Xuất xứ')->maxLength(80),
                    F\TagsInput::make('skin_types')->label('Loại da phù hợp')->default([])->nestedRecursiveRules(['string', 'max:80']),
                ]),
                S\Section::make('Trước khi lưu')->schema([
                    F\Placeholder::make('publication-help')->hiddenLabel()->content('Xuất bản cần thương hiệu, danh mục, ảnh chính và ít nhất một phiên bản có giá. Chỉ cần tên để lưu nháp khi chưa nhập phiên bản.'),
                    F\Placeholder::make('stock-help')->hiddenLabel()->content('Chưa nhập kho: sản phẩm sẽ hiển thị hết hàng. Nút nhập kho ở mỗi phiên bản cho phép tạo lô ngay trong lượt lưu này.'),
                ]),
            ])->columnSpan(['lg' => 3])->extraAttributes(['class' => 'product-create-sidebar']),
        ])->columnSpanFull()];
    }

    private static function variantDetails(): array
    {
        return [
            F\Toggle::make('receive_stock')->label('Nhập kho lần đầu')->default(false)->live(),
            S\Group::make([
                F\TextInput::make('batch_code')->label('Mã lô')->maxLength(80)->required(),
                F\TextInput::make('quantity')->label('Số lượng nhập')->integer()->minValue(1)->maxValue(2147483647)->required(),
                F\DatePicker::make('mfg_date')->label('Ngày sản xuất')->beforeOrEqual('expiry_date'),
                F\DatePicker::make('expiry_date')->label('Hạn sử dụng')->required(),
                Fields::money('import_price', 'Giá nhập'),
            ])->columns(2)->visible(fn (Get $get) => (bool) $get('receive_stock')),
            S\Section::make('Thông tin thêm')->compact()->schema([
                F\TextInput::make('barcode')->label('Mã vạch')->maxLength(50),
                Fields::money('cost_price', 'Giá vốn'),
                F\TextInput::make('weight_gram')->label('Khối lượng (g)')->integer()->minValue(0)->maxValue(2147483647),
                F\KeyValue::make('option_values')->label('Thuộc tính phiên bản')->helperText('color = mã màu; shade = sắc độ; size = dung tích hoặc quy cách.')->default([])->columnSpanFull(),
            ])->columns(2),
        ];
    }
}
