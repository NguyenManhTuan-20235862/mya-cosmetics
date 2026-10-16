<?php
namespace App\Filament\Resources\ProductResource\RelationManagers;

use App\Filament\Support\Fields;
use Filament\Forms\Components as F;
use Filament\Schemas\Schema;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns as T;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class ImagesRelationManager extends RelationManager
{
    protected static string $relationship = 'images';
    protected static ?string $title = 'Ảnh sản phẩm';
    protected static ?string $modelLabel = 'ảnh';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool { return auth()->user()?->isBackoffice() ?? false; }
    protected function can(string $action, ?Model $record = null): bool
    {
        return (auth()->user()?->isAdmin() ?? false) && in_array($action, ['viewAny', 'view', 'create', 'update', 'delete'], true);
    }

    public function form(Schema $form): Schema
    {
        return $form->components([
            Fields::image('storage_path', 'Ảnh', 'products')->required(),
            F\Select::make('variant_id')->label('Chỉ dùng cho phiên bản')->relationship('variant', 'sku',
                modifyQueryUsing: fn ($query) => $query->where('product_id', $this->getOwnerRecord()->getKey()))
                ->searchable()->allowHtml()
                ->getSearchResultsUsing(fn(string $search)=>\App\Filament\Support\CatalogChoices::search($search,false,$this->getOwnerRecord()->getKey()))
                ->getOptionLabelUsing(fn($value)=>\App\Filament\Support\CatalogChoices::selected($value))
                ->exists('product_variants', 'id', modifyRuleUsing: fn ($rule) => $rule->where('product_id', $this->getOwnerRecord()->getKey())),
            F\TextInput::make('alt_text')->label('Mô tả ảnh')->maxLength(255),
            F\TextInput::make('sort_order')->label('Thứ tự')->integer()->minValue(0)->maxValue(2147483647)->default(0)->required(),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            T\ImageColumn::make('storage_path')->label('Ảnh')->getStateUsing(fn (Model $record) => route('admin.media', ['path' => $record->storage_path])),
            T\TextColumn::make('alt_text')->label('Mô tả'),
            T\TextColumn::make('variant.sku')->label('Phiên bản')->placeholder('Tất cả phiên bản'),
            T\TextColumn::make('sort_order')->label('Thứ tự')->sortable(),
        ])->defaultSort('sort_order')->headerActions([
            \Filament\Actions\CreateAction::make()->label('Thêm ảnh')->databaseTransaction(),
        ])->recordActions([
            \Filament\Actions\EditAction::make()->label('Sửa')->databaseTransaction(),
            \Filament\Actions\DeleteAction::make()->label('Gỡ ảnh')->databaseTransaction(),
        ])->toolbarActions([]);
    }
}

