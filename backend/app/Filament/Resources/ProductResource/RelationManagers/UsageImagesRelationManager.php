<?php

namespace App\Filament\Resources\ProductResource\RelationManagers;

use App\Filament\Support\Fields;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class UsageImagesRelationManager extends ImagesRelationManager
{
    protected static string $relationship = 'usageImages';
    protected static ?string $title = 'Ảnh swatch / khi sử dụng';

    public function form(Schema $form): Schema
    {
        return $form->components([
            Fields::image('storage_path', 'Ảnh swatch / khi sử dụng', 'products')->required()
                ->helperText('Ảnh đúng dòng sản phẩm khi bôi lên da hoặc thao tác sử dụng. Không dùng ảnh thay thế từ sản phẩm khác.'),
            TextInput::make('alt_text')->label('Mô tả ảnh và màu được minh họa')->required()->maxLength(255),
        ]);
    }

    public function table(Table $table): Table
    {
        return parent::table($table)->headerActions([
            \Filament\Actions\CreateAction::make()->label('Thêm ảnh sử dụng')->databaseTransaction()
                ->visible(fn () => !$this->getOwnerRecord()->usageImages()->exists()),
        ]);
    }
}
