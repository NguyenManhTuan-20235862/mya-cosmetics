<?php
namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Models\ContactMessage;
use Filament\Forms\Components as F;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns as T;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ContactMessageResource extends AdminResource
{
    protected static ?string $model = ContactMessage::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';
    protected static \UnitEnum|string|null $navigationGroup = 'Tư vấn';
    protected static ?string $modelLabel = 'Yêu cầu tư vấn';
    protected static ?string $pluralModelLabel = 'Yêu cầu tư vấn';
    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder {
        $query = parent::getEloquentQuery();
        if (!auth()->user()?->isAdmin()) {
            $query->where(fn ($q) => $q->where('assigned_to', auth()->id())->orWhere(fn ($q) => $q->whereNull('assigned_to')->where('status', 'new')))
                ->select(['contact_messages.id','name','product_id','variant_id','source','status','assigned_to','created_at','updated_at'])
                ->selectRaw("CASE WHEN phone IS NULL THEN NULL ELSE repeat('•', GREATEST(4, char_length(phone)-3)) || right(phone,3) END AS phone")
                ->selectRaw("CASE WHEN email IS NULL THEN NULL ELSE left(email,1) || '•••@•••' END AS email");
        }
        return $query;
    }

    public static function form(Schema $form): Schema
    {
        return $form->components([
            F\Hidden::make('expected_status'), F\Hidden::make('expected_assignee'),
            F\TextInput::make('name')->label('Khách hàng')->disabled()->dehydrated(false),
            F\TextInput::make('phone')->label('Điện thoại')->disabled()->dehydrated(false),
            F\TextInput::make('email')->label('Email')->disabled()->dehydrated(false),
            F\Select::make('product_id')->label('Sản phẩm')->relationship('product', 'name')->disabled()->dehydrated(false),
            F\Select::make('variant_id')->label('Mã hàng (SKU)')->relationship('variant', 'sku')->disabled()->dehydrated(false),
            F\TextInput::make('source')->label('Nguồn')->disabled()->dehydrated(false),
            F\Textarea::make('message')->label('Nội dung khách gửi')->disabled()->dehydrated(false)->columnSpanFull(),
            F\Select::make('status')->label('Trạng thái')->options(self::STATUSES)->required(),
            F\Select::make('assigned_to')->label('Người phụ trách')->relationship('assignee', 'name',
                modifyQueryUsing: fn (Builder $query) => $query->where('is_active', true)->whereIn('role', ['admin', 'staff']))
                ->searchable()->preload()
                ->visible(fn () => auth()->user()?->isAdmin())->dehydrated(fn () => auth()->user()?->isAdmin())
                ->exists('users', 'id', modifyRuleUsing: fn ($rule) => $rule->where('is_active', true)->whereIn('role', ['admin', 'staff'])),
            F\Textarea::make('internal_note')->label('Ghi chú nội bộ')->maxLength(10000)->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->stackedOnMobile()->recordAction(null)->recordUrl(null)->columns([
            T\TextColumn::make('created_at')->label('Ngày gửi')->dateTime('d/m/Y H:i')->sortable(),
            T\TextColumn::make('name')->label('Khách hàng')->searchable()->wrap(),
            T\TextColumn::make('phone')->label('Điện thoại')->searchable()->toggleable(isToggledHiddenByDefault: true)
                ->formatStateUsing(fn ($state) => \App\Support\ContactMask::phone($state)),
            T\TextColumn::make('email')->label('Email')->searchable()->toggleable(isToggledHiddenByDefault: true)
                ->formatStateUsing(fn ($state) => \App\Support\ContactMask::email($state)),
            T\TextColumn::make('product.name')->label('Sản phẩm')->wrap()->toggleable(isToggledHiddenByDefault: true),
            T\TextColumn::make('status')->label('Trạng thái')->badge()->formatStateUsing(fn (string $state) => self::STATUSES[$state] ?? $state),
            T\TextColumn::make('assignee.name')->label('Phụ trách')->wrap()->placeholder('Chưa phân công'),
        ])->filters([\Filament\Tables\Filters\SelectFilter::make('status')->label('Trạng thái')->options(self::STATUSES)])->recordActions([
            \Filament\Actions\Action::make('claim')->label('Nhận tư vấn')->requiresConfirmation()
                ->button()->extraAttributes(['style' => 'min-height:44px'])
                ->authorize(fn (ContactMessage $record) => auth()->user()?->isBackoffice() && $record->assigned_to === null && $record->status === 'new')
                ->action(fn (ContactMessage $record, $livewire) => \App\Filament\Support\ActionValidation::run($livewire,
                    fn () => app(\App\Services\ConsultationService::class)->claim(auth()->user(), $record->id))),
            \Filament\Actions\EditAction::make()->label('Xem và xử lý')->databaseTransaction()
                ->button()->extraAttributes(['style' => 'min-height:44px'])
                ->fillForm(fn (ContactMessage $record) => app(\App\Services\ConsultationService::class)->details(auth()->user(), $record->id))
                ->using(fn (ContactMessage $record, array $data, $livewire) => \App\Filament\Support\ActionValidation::run($livewire,
                    fn () => app(\App\Services\ConsultationService::class)->update(auth()->user(), $record->id, $data))),
        ])->toolbarActions([])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ContactMessageResource\Pages\ManageContactMessage::route('/')];
    }

    public const STATUSES = ['new' => 'Mới', 'in_progress' => 'Đang xử lý', 'resolved' => 'Đã giải quyết', 'closed' => 'Đã đóng'];
    public static function canCreate(): bool { return false; }
}

