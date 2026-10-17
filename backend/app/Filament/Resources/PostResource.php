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
            F\Toggle::make('is_published')->label('Cho phép xuất bản')->default(false)
                ->helperText('Bài chỉ công khai khi bật và đến ngày xuất bản. Ngày trong tương lai là hẹn lịch.'),
            F\DateTimePicker::make('published_at')->label('Ngày xuất bản')
                ->helperText('Tự đặt thời gian hiện tại khi xuất bản lần đầu nếu để trống.'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->stackedOnMobile()->recordAction(null)->recordUrl(null)->columns([
            T\TextColumn::make('title')->label('Tiêu đề')->searchable()->sortable()->wrap(),
            T\TextColumn::make('author.name')->label('Tác giả')->wrap()->toggleable(isToggledHiddenByDefault: true),
            T\TextColumn::make('publication_status')->label('Trạng thái')
                ->getStateUsing(fn (Post $record) => !$record->is_published || !$record->published_at
                    ? 'Bản nháp' : ($record->published_at->isFuture() ? 'Hẹn lịch' : 'Đang công khai'))
                ->badge()->color(fn (string $state) => match ($state) {
                    'Đang công khai' => 'success',
                    'Hẹn lịch' => 'warning',
                    default => 'gray',
                }),
            T\TextColumn::make('published_at')->label('Ngày xuất bản')->dateTime('d/m/Y H:i')->sortable(),
        ])->filters([\Filament\Tables\Filters\TernaryFilter::make('is_published')->label('Cho phép xuất bản'),
            \Filament\Tables\Filters\SelectFilter::make('author')->label('Tác giả')->relationship('author', 'name')])
            ->recordActions([
                \Filament\Actions\ViewAction::make()->label('Xem nội dung')->button()->extraAttributes(['style' => 'min-height:44px']),
                \Filament\Actions\EditAction::make()->label('Sửa')->button()->extraAttributes(['style' => 'min-height:44px'])->databaseTransaction(),
            ])->toolbarActions([])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => PostResource\Pages\ManagePost::route('/')];
    }

}

