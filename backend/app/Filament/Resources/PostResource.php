<?php
namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Models\Post;
use Filament\Forms\Components as F;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns as T;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PostResource extends AdminResource
{
    protected static ?string $model = Post::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-document-text';
    protected static \UnitEnum|string|null $navigationGroup = 'Nội dung';
    protected static ?string $modelLabel = 'Bài viết';
    protected static ?string $pluralModelLabel = 'Bài viết';
    protected static ?int $navigationSort = 2;

    public static function form(Schema $form): Schema
    {
        return $form->components([
            Fields::name('title', 280), Fields::slug(280),
            F\Textarea::make('excerpt')->label('Tóm tắt')->maxLength(2000)->columnSpanFull(),
            F\Textarea::make('content')->label('Nội dung (văn bản)')->required()->rows(12)->columnSpanFull(),
            Fields::image('thumbnail_path', 'Ảnh đại diện', 'posts'),
            F\Select::make('author_id')->label('Tác giả')->relationship('author', 'name',
                modifyQueryUsing: fn (Builder $query) => $query->whereIn('role', ['admin', 'staff']))
                ->searchable()->preload()->default(fn () => auth()->id()),
            F\Toggle::make('is_published')->label('Xuất bản')->default(false),
            F\DateTimePicker::make('published_at')->label('Ngày xuất bản')
                ->helperText('Tự đặt thời gian hiện tại khi xuất bản lần đầu nếu để trống.'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            T\TextColumn::make('title')->label('Tiêu đề')->searchable()->sortable(),
            T\TextColumn::make('author.name')->label('Tác giả'),
            T\IconColumn::make('is_published')->label('Xuất bản')->boolean(),
            T\TextColumn::make('published_at')->label('Ngày xuất bản')->dateTime('d/m/Y H:i')->sortable(),
        ])->filters([\Filament\Tables\Filters\TernaryFilter::make('is_published')->label('Xuất bản'),
            \Filament\Tables\Filters\SelectFilter::make('author')->label('Tác giả')->relationship('author', 'name')])
            ->recordActions([\Filament\Actions\ViewAction::make()->label('Xem nội dung'), \Filament\Actions\EditAction::make()->label('Sửa')->databaseTransaction()])->toolbarActions([])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => PostResource\Pages\ManagePost::route('/')];
    }

}

