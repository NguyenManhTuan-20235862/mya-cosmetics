<?php
namespace App\Filament\Resources;
use App\Models\Review;
use Filament\Forms\Components as F;
use Filament\Tables\Columns as T;
class ReviewResource extends AdminResource {
    protected static ?string $model = Review::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-star';
    protected static \UnitEnum|string|null $navigationGroup = 'Bán hàng';
    protected static ?string $modelLabel = 'Đánh giá'; protected static ?string $pluralModelLabel = 'Đánh giá';
    public static function form(\Filament\Schemas\Schema $schema): \Filament\Schemas\Schema { return $schema->components([
        F\Placeholder::make('purchase')->label('Sản phẩm và đơn hàng đã mua')->content(fn (?Review $record) => $record ? implode(' / ', array_filter([$record->product->name, ...array_reverse($record->purchase())])) : ''),
        F\TextInput::make('rating')->label('Số sao')->disabled()->dehydrated(false),
        F\Textarea::make('content')->label('Nội dung khách')->disabled()->dehydrated(false),
        F\Placeholder::make('images')->label('Ảnh')->content(fn (?Review $record) => $record ? view('filament.reviews.images', ['review' => $record]) : ''),
        F\Toggle::make('is_approved')->label('Hiển thị đánh giá')->helperText('Bật để khách xem đánh giá trên website; tắt để ẩn.')->required(), F\Textarea::make('admin_reply')->label('Phản hồi shop')->helperText('Phản hồi hiển thị cùng đánh giá đã được duyệt.')->maxLength(5000),
    ]); }
    public static function table(\Filament\Tables\Table $table): \Filament\Tables\Table { return $table->stackedOnMobile()->columns([
        T\TextColumn::make('product.name')->label('Sản phẩm')->wrap()->searchable(), T\TextColumn::make('purchase_sku')->state(fn (Review $record) => $record->purchase()['sku'])->label('Mã hàng (SKU)')->toggleable(isToggledHiddenByDefault: true),
        T\TextColumn::make('rating')->label('Sao'), T\TextColumn::make('image_count')->label('Ảnh')->state(fn (Review $record) => count($record->image_paths) ?: '—'),
        T\TextColumn::make('content')->label('Nội dung')->wrap()->limit(140),
        T\TextColumn::make('purchase_code')->state(fn (Review $record) => $record->purchase()['order_code'])->label('Đơn')->toggleable(isToggledHiddenByDefault: true)->url(fn ($record) => $record->order_id ? OrderResource::getUrl('view', ['record' => $record->order_id]) : null),
        T\IconColumn::make('is_approved')->label('Đã duyệt')->boolean(), T\TextColumn::make('created_at')->label('Ngày')->dateTime('d/m/Y H:i')->toggleable(isToggledHiddenByDefault: true),
    ])->recordAction(null)->recordUrl(null)->filters([\Filament\Tables\Filters\TernaryFilter::make('is_approved')->label('Đã duyệt'),
        \Filament\Tables\Filters\SelectFilter::make('rating')->label('Sao')->options(array_combine(range(1,5), range(1,5))),
        \Filament\Tables\Filters\SelectFilter::make('product')->label('Sản phẩm')->relationship('product', 'name')->searchable()])
        ->recordActions([\Filament\Actions\EditAction::make()->label('Duyệt / phản hồi')->button()->extraAttributes(['style' => 'min-height:44px'])->using(fn (Review $record, array $data, $livewire) =>
            \App\Filament\Support\ActionValidation::run($livewire, fn () => app(\App\Services\ReviewService::class)->moderate(auth()->user(), $record->id, $data)))])
        ->toolbarActions([\Filament\Actions\BulkAction::make('approve')->label('Duyệt các đánh giá đã chọn')->requiresConfirmation()
            ->authorize(fn () => auth()->user()?->isBackoffice())->action(function (\Illuminate\Support\Collection $records) {
                foreach ($records as $record) { app(\App\Services\ReviewService::class)->moderate(auth()->user(), $record->id, ['is_approved' => true, 'admin_reply' => $record->admin_reply]); }
            })->deselectRecordsAfterCompletion()])->defaultSort('created_at', 'desc'); }
    public static function getPages(): array { return ['index' => ReviewResource\Pages\ManageReviews::route('/')]; }
}
