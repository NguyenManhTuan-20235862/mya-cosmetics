<?php
namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Filament\Support\ActionValidation;
use App\Services\{AuditService, OrderService, OrderStatusService};
use Filament\Actions\Action;
use Filament\Forms\Components as F;
use Filament\Schemas\Components\Utilities\{Get, Set};

class ViewOrder extends \Filament\Resources\Pages\ViewRecord
{
    protected static string $resource = OrderResource::class;
    protected string $view = 'filament.orders.view';

    public function mount(int|string $record): void
    {
        parent::mount($record);
        app(AuditService::class)->record(auth()->user(), 'order.contact_viewed', $this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        $actions = [Action::make('print')->label('In phiếu giao')->url(fn () => route('admin.orders.print', $this->getRecord()))->openUrlInNewTab(),
            Action::make('contact')->label('Sửa liên hệ')->visible(fn () => $this->getRecord()->status === 'new')
                ->schema([F\Hidden::make('expected_revision'), ...OrderResource::contactFields()])->fillForm(fn () => $this->contactData())
                ->action(fn (array $data, $livewire) => $this->execute($livewire, fn () => app(OrderService::class)->updateContact(auth()->user(), $this->getRecord()->id, $data))),
            Action::make('note')->label('Ghi chú nội bộ')->schema([F\Textarea::make('internal_note')->label('Ghi chú')->maxLength(2000)])
                ->fillForm(fn () => ['internal_note' => $this->getRecord()->internal_note])
                ->action(fn (array $data, $livewire) => $this->execute($livewire, fn () => app(OrderService::class)->note(auth()->user(), $this->getRecord()->id, $data['internal_note'] ?? null))),
            $this->adjustAction()];
        foreach (array_keys(OrderService::STATUSES) as $next) {
            if ($next === 'new') { continue; }
            $fields = [F\Hidden::make('expected_status')];
            if (in_array($next, ['cancelled', 'returned'])) { $fields[] = F\Textarea::make('reason')->label('Lý do')->required()->maxLength(2000); }
            if ($next === 'shipping') { $fields[] = F\TextInput::make('carrier')->label('Đơn vị giao')->maxLength(50); $fields[] = F\TextInput::make('tracking_code')->label('Mã vận đơn')->maxLength(80); }
            if ($next === 'returned') {
                $fields[] = F\Checkbox::make('received_all')->label('Đã nhận đủ toàn bộ hàng về shop')->accepted()->required();
                $fields[] = F\Repeater::make('damaged')->label('Hàng đã mở / hỏng, không bán lại')->schema([
                    F\Select::make('batch_id')->label('Lô thuộc đơn')->options(fn () => $this->getRecord()->items()->with('batch')->get()
                        ->mapWithKeys(fn ($item) => [$item->batch_id => $item->sku . ' / ' . $item->batch->batch_code])->all())->required(),
                    F\TextInput::make('quantity')->label('Số hỏng')->integer()->minValue(0)->required(),
                ])->defaultItems(0)->helperText('Nhập số không bán lại của từng lô. Hàng hết hạn được tự loại khỏi tồn bán được. V1 chỉ nhận hoàn toàn bộ đơn.') ;
            }
            $actions[] = Action::make($next)->label(OrderService::STATUSES[$next])->requiresConfirmation()->schema($fields)
                ->visible(fn () => in_array($next, OrderStatusService::NEXT[$this->getRecord()->status] ?? [], true))
                ->fillForm(fn () => ['expected_status' => $this->getRecord()->status])
                ->action(fn (array $data, $livewire) => $this->execute($livewire, fn () => app(OrderStatusService::class)->transition(
                    auth()->user(), $this->getRecord()->id, $data['expected_status'], $next, $data)));
        }
        return $actions;
    }

    private function execute($livewire, callable $operation): mixed
    {
        abort_unless(auth()->user()?->isBackoffice(), 403);
        $result = ActionValidation::run($livewire, $operation);
        $this->getRecord()->refresh();
        \Filament\Notifications\Notification::make()->title('Đã lưu thao tác đơn hàng')->success()->send();
        return $result;
    }

    private function contactData(): array
    {
        $order = $this->getRecord();
        return $order->only(['receiver_name', 'receiver_phone', 'receiver_email', 'customer_note']) + $order->shipping_address +
            ['expected_revision' => app(OrderService::class)->revision($order)];
    }

    private function adjustAction(): Action
    {
        return Action::make('adjust')->label('Điều chỉnh / chốt phí giao')->visible(fn () => auth()->user()?->isAdmin() && $this->getRecord()->status === 'new')
            ->authorize(fn () => auth()->user()?->isAdmin())->schema([
                F\Hidden::make('expected_revision'),
                ...OrderResource::itemFields(), F\Textarea::make('reason')->label('Lý do điều chỉnh')->required()->maxLength(2000),
                \Filament\Schemas\Components\Actions::make([Action::make('previewAdjustment')->label('Xem tổng tiền mới')
                    ->action(function (Get $get, Set $set, $livewire) {
                        $quote = ActionValidation::run($livewire, fn () => app(OrderService::class)->previewAdjustment(auth()->user(), $this->getRecord()->id,
                            ['items' => $get('items'), 'shipping_fee' => $get('shipping_fee'), 'discount_amount' => $get('discount_amount'), 'coupon_code' => $get('coupon_code')]));
                        $set('preview_total', $quote['total']);
                    })])->key('adjust-preview'),
                F\TextInput::make('preview_total')->label('Tổng mới (VND) — bấm xem tổng trước khi lưu')->readOnly()->integer()->required(),
            ])->fillForm(fn () => ['items' => $this->getRecord()->items()->get(['variant_id', 'quantity'])->toArray(),
                'shipping_fee' => $this->getRecord()->shipping_fee, 'discount_amount' => $this->getRecord()->coupon_id ? 0 : $this->getRecord()->discount_amount,
                'coupon_code' => $this->getRecord()->coupon_code,
                'expected_revision' => app(OrderService::class)->revision($this->getRecord())])
            ->action(fn (array $data, $livewire) => $this->execute($livewire, fn () => app(OrderService::class)->adjust(auth()->user(), $this->getRecord()->id, $data)));
    }
}
