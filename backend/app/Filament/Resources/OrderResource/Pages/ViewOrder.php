<?php
namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Filament\Support\ActionValidation;
use App\Services\{AuditService, OrderService, OrderStatusService};
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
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
        if (\App\Services\StoreOwnedWrites::enabled()) return [Action::make('print')->label('In chứng từ lịch sử')->url(fn () => route('admin.orders.print', $this->getRecord()))->openUrlInNewTab()];
        $actions = [$this->shippingAction()];
        $secondaryActions = [Action::make('print')->label('In phiếu giao')->color('gray')->url(fn () => route('admin.orders.print', $this->getRecord()))->openUrlInNewTab(),
            Action::make('contact')->label('Sửa liên hệ')->color('gray')->visible(fn () => $this->getRecord()->status === 'new')
                ->schema([F\Hidden::make('expected_revision'), ...OrderResource::contactFields()])->fillForm(fn () => $this->contactData())
                ->action(fn (array $data, $livewire) => $this->execute($livewire, fn () => app(OrderService::class)->updateContact(auth()->user(), $this->getRecord()->id, $data),'Đã cập nhật thông tin liên hệ')),
            Action::make('note')->label('Ghi chú nội bộ')->color('gray')->schema([F\Textarea::make('internal_note')->label('Ghi chú')->maxLength(2000)])
                ->fillForm(fn () => ['internal_note' => $this->getRecord()->internal_note])
                ->action(fn (array $data, $livewire) => $this->execute($livewire, fn () => app(OrderService::class)->note(auth()->user(), $this->getRecord()->id, $data['internal_note'] ?? null),'Đã lưu ghi chú nội bộ')),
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
            $labels=['confirmed'=>'Xác nhận đơn','packing'=>'Bắt đầu đóng gói','shipping'=>'Đã gửi hàng','delivered'=>'Đã giao thành công','cancelled'=>'Hủy đơn','returned'=>'Nhận hoàn toàn bộ đơn'];
            $messages=['confirmed'=>'Xác nhận sẽ trừ hàng còn hạn và tiêu lượt mã giảm giá. Đơn mới chưa giữ hàng.',
                'cancelled'=>$this->getRecord()->status==='new'?'Đơn mới chưa trừ kho. Hủy đơn không phát sinh hoàn kho.':'Hàng đã trừ sẽ được hoàn theo lô; lượt mã giảm giá đã dùng không được hoàn.',
                'returned'=>'Chỉ xác nhận khi đã nhận đủ hàng về shop. Khai báo hàng đã mở/hỏng; lượt mã giảm giá đã dùng không được hoàn.'];
            $isSecondary = in_array($next, ['cancelled', 'returned'], true);
            $action = Action::make($next)->label($labels[$next])->color($isSecondary ? 'danger' : 'primary')
                ->modalHeading($labels[$next])->modalDescription($messages[$next]??'Kiểm tra thông tin trước khi cập nhật trạng thái đơn.')
                ->modalSubmitActionLabel($labels[$next])->requiresConfirmation()->schema($fields)
                ->disabled(fn () => $next === 'confirmed' && $this->getRecord()->shipping_fee_status === 'pending')
                ->visible(fn () => in_array($next, OrderStatusService::NEXT[$this->getRecord()->status] ?? [], true)
                    && ($next !== 'confirmed' || $this->getRecord()->shipping_fee_status !== 'pending'))
                ->fillForm(fn () => ['expected_status' => $this->getRecord()->status])
                ->action(fn (array $data, $livewire) => $this->execute($livewire, fn () => app(OrderStatusService::class)->transition(
                    auth()->user(), $this->getRecord()->id, $data['expected_status'], $next, $data)));

            if ($isSecondary) {
                $secondaryActions[] = $action;
            } else {
                $actions[] = $action;
            }
        }
        $actions[] = ActionGroup::make($secondaryActions)->label('Thao tác khác')->button()->color('gray');

        return $actions;
    }

    private function execute($livewire, callable $operation,?string $message=null): mixed
    {
        abort_unless(auth()->user()?->isBackoffice(), 403);
        $result = ActionValidation::run($livewire, $operation);
        $this->getRecord()->refresh();
        \Filament\Notifications\Notification::make()->title($message??'Đơn hàng: '.OrderService::STATUSES[$this->getRecord()->status])->success()->send();
        return $result;
    }

    private function contactData(): array
    {
        $order = $this->getRecord();
        return $order->only(['receiver_name', 'receiver_phone', 'receiver_email', 'customer_note']) + $order->shipping_address +
            ['expected_revision' => app(OrderService::class)->revision($order)];
    }

    private function shippingAction(): Action
    {
        return Action::make('settleShipping')->label('Chốt phí giao hàng')->color(fn()=>$this->getRecord()->shipping_fee_status==='pending'?'primary':'gray')
            ->visible(fn()=>auth()->user()?->isAdmin() && $this->getRecord()->status==='new')
            ->authorize(fn()=>auth()->user()?->isAdmin())->modalDescription('Chỉ cập nhật phí giao; giữ nguyên sản phẩm, đơn giá và mức giảm của đơn.')
            ->schema([F\Hidden::make('expected_revision'),
                F\TextInput::make('shipping_fee')->label('Phí giao hàng')->suffix('₫')->integer()->minValue(0)->maxValue(OrderService::MAX_MONEY)->required()->live(onBlur:true)
                    ->helperText('Nhập 0 nếu shop xác nhận miễn phí giao hàng.'),
                F\Placeholder::make('shipping_total')->label('Tổng sau khi chốt phí')->content(fn(Get $get)=>number_format((int)$this->getRecord()->subtotal-(int)$this->getRecord()->discount_amount+(int)$get('shipping_fee')).' ₫'),
                F\Textarea::make('reason')->label('Ghi chú chốt phí')->required()->maxLength(2000),])
            ->fillForm(fn()=>['shipping_fee'=>$this->getRecord()->shipping_fee,'expected_revision'=>app(OrderService::class)->revision($this->getRecord())])
            ->modalSubmitActionLabel('Lưu phí giao hàng')
            ->action(fn(array $data,$livewire)=>$this->execute($livewire,fn()=>app(OrderService::class)->settleShipping(auth()->user(),$this->getRecord()->id,$data),'Đã chốt phí giao hàng'));
    }

    private function adjustAction(): Action
    {
        return Action::make('adjust')->label('Điều chỉnh đơn')->color('gray')->modalDescription('Thay đổi hàng mua có thể áp dụng giá bán hiện tại. Bấm xem tổng và đối chiếu trước khi lưu.')->visible(fn () => auth()->user()?->isAdmin() && $this->getRecord()->status === 'new')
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
            ->action(fn (array $data, $livewire) => $this->execute($livewire, fn () => app(OrderService::class)->adjust(auth()->user(), $this->getRecord()->id, $data),'Đã điều chỉnh đơn hàng'));
    }
}
