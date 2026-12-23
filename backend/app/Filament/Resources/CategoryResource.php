<?php
namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Models\Category;
use Filament\Forms\Components as F;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns as T;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CategoryResource extends AdminResource
{
    protected static ?string $model = Category::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-folder';
    protected static \UnitEnum|string|null $navigationGroup = 'Danh mục';
    protected static ?string $modelLabel = 'Danh mục sản phẩm';
    protected static ?string $pluralModelLabel = 'Danh mục sản phẩm';
    protected static ?int $navigationSort = 2;

    public static function form(Schema $form): Schema
    {
        return $form->components([
            Fields::name()->disabled(fn()=>\App\Services\StoreOwnedWrites::enabled()), Fields::slug(),
            F\Select::make('parent_id')->disabled(fn()=>\App\Services\StoreOwnedWrites::enabled())->label('Danh mục cha')->relationship('parent', 'name',
                modifyQueryUsing: fn (Builder $query, ?Model $record) => $query->whereNull('parent_id')->when($record, fn (Builder $q) => $q->whereKeyNot($record->getKey())))
                ->visible(fn (?Model $record, $livewire) => $record ? $record->parent_id !== null : $livewire->activeTab === 'children')
                ->required()->default(fn ($livewire) => $livewire->tableFilters['parent_id']['value'] ?? null)
                ->searchable()->preload()->rules(fn (?Model $record) => [
                    function (string $attribute, $value, \Closure $fail) use ($record) {
                        $seen = $record ? [(string) $record->getKey()] : [];
                        while ($value !== null) {
                            if (in_array((string) $value, $seen, true)) { $fail('Danh mục cha tạo thành vòng lặp.'); return; }
                            $seen[] = (string) $value;
                            $value = Category::query()->whereKey($value)->value('parent_id');
                        }
                    },
                ]),
            Fields::image('image_path','Ảnh đại diện danh mục','categories')->helperText('Một ảnh riêng cho danh mục này. Tối đa 5 MB; nên dùng ảnh vuông khoảng 800 × 800px.'),
            F\TextInput::make('image_alt')->label('Mô tả ảnh')->maxLength(255)->placeholder('Ví dụ: Các dòng son môi của Mya')->helperText('Để trống sẽ dùng tên danh mục làm mô tả ảnh.'),
            F\TextInput::make('sort_order')->label('Thứ tự')->integer()->minValue(0)->maxValue(2147483647)->default(0)->required(),
            F\Toggle::make('is_active')->disabled(fn()=>\App\Services\StoreOwnedWrites::enabled())->label('Đang hoạt động')->default(true)->helperText('Tắt danh mục cha sẽ ẩn cả nhánh danh mục và sản phẩm thuộc nhánh đó trên website.'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->stackedOnMobile()->columns([
            T\ImageColumn::make('image_path')->label('Ảnh')->getStateUsing(fn(Category $record)=>$record->image_path ? route('admin.media',['path'=>$record->image_path]) : null)->imageSize(48),
            T\TextColumn::make('name')->label('Tên')->wrap()->searchable()->sortable(),
            T\TextColumn::make('parent.name')->label('Danh mục cha')->visible(fn($livewire)=>$livewire->activeTab==='children'),
            T\TextColumn::make('children_count')->counts('children')->label('Danh mục con')->visible(fn($livewire)=>$livewire->activeTab!=='children'),
            T\TextColumn::make('products_count')->counts('products')->label('Sản phẩm trực tiếp'),
            T\TextColumn::make('sort_order')->label('Thứ tự')->sortable()->toggleable(isToggledHiddenByDefault: true),
            T\IconColumn::make('is_active')->label('Hoạt động')->boolean(),
        ])->recordAction(null)->recordUrl(null)->filters([
            \Filament\Tables\Filters\SelectFilter::make('parent_id')->label('Danh mục cha')->options(fn()=>Category::whereNull('parent_id')->orderBy('sort_order')->pluck('name','id')->all())->searchable()
                ->visible(fn($livewire)=>$livewire->activeTab==='children'),
            \Filament\Tables\Filters\TernaryFilter::make('is_active')->label('Hoạt động'),
        ])->recordActions([\Filament\Actions\ActionGroup::make([
            \Filament\Actions\Action::make('children')->label('Xem danh mục con')->extraAttributes(['style' => 'min-height:44px'])->icon('heroicon-o-folder-open')->visible(fn(Category $record)=>$record->parent_id===null)
                ->action(fn(Category $record,$livewire)=>$livewire->showChildren($record->id)),
            \Filament\Actions\Action::make('banners')->label('Quản lý banner')->extraAttributes(['style' => 'min-height:44px'])->icon('heroicon-o-photo')
                ->visible(fn()=>BannerResource::canViewAny())->url(fn(Category $record)=>self::bannerUrl($record)),
            \Filament\Actions\ViewAction::make()->label('Xem')->extraAttributes(['style' => 'min-height:44px']), \Filament\Actions\EditAction::make()->label('Sửa')->extraAttributes(['style' => 'min-height:44px'])->databaseTransaction()
                ->extraModalFooterActions(fn(Category $record)=>BannerResource::canViewAny() ? [\Filament\Actions\Action::make('categoryBanners')
                    ->label('Quản lý banner của danh mục này')->url(self::bannerUrl($record))->color('gray')->openUrlInNewTab()] : []),
        ])->label('Thao tác')->button()->extraAttributes(['style' => 'min-height:44px'])])->toolbarActions([])
            ->defaultSort('sort_order', 'asc');
    }

    public static function getPages(): array
    {
        return ['index' => CategoryResource\Pages\ManageCategory::route('/')];
    }

    public static function bannerUrl(Category $record): string
    {
        return BannerResource::getUrl('index',['filters'=>['position'=>['value'=>'category'],'category_id'=>['value'=>(string)$record->id]]]);
    }

}

