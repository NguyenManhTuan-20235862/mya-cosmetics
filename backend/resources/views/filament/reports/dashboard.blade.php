<x-filament-panels::page>
    @php($report=$this->report())
    <section class="space-y-3">
        <h2 class="text-xl font-semibold">Công việc hiện tại</h2>
        <div class="grid gap-4 sm:grid-cols-3">
            @foreach(\App\Services\ReportService::STATUSES as $status=>$label)
                <a class="rounded-xl border p-4" href="{{ \App\Filament\Resources\OrderResource::getUrl() }}?activeTab={{ $status }}">{{ $label }}: <strong>{{ $report['counts'][$status]??0 }}</strong></a>
            @endforeach
            <a class="rounded-xl border p-4" href="{{ \App\Filament\Pages\StockAlerts::getUrl() }}">SKU tồn thấp: <strong>{{ $report['low_stock'] }}</strong></a>
            <a class="rounded-xl border p-4" href="{{ \App\Filament\Pages\StockAlerts::getUrl() }}">Lô sắp hết hạn / đã hết hạn: <strong>{{ $report['expiry'] }}</strong></a>
            <a class="rounded-xl border p-4" href="{{ \App\Filament\Resources\ContactMessageResource::getUrl() }}?activeTab=pending">Tư vấn chờ xử lý trong quyền: <strong>{{ $report['contacts'] }}</strong></a>
        </div>
        <p class="text-sm">Số đếm trên phản ánh trạng thái hiện tại. Đơn mới chưa bảo đảm còn hàng.</p>
    </section>
    @if(isset($report['finance']))
        <section class="space-y-4">
            <h2 class="text-xl font-semibold">Giá trị đơn đã giao</h2>
            <form wire:submit="apply" class="flex flex-wrap gap-3 items-end">
                <label>Từ ngày <input class="rounded border" type="date" wire:model="from" required></label>
                <label>Đến ngày <input class="rounded border" type="date" wire:model="to" required></label>
                <x-filament::button type="submit">Xem báo cáo</x-filament::button>
            </form>
            @error('from')<p>{{ $message }}</p>@enderror @error('to')<p>{{ $message }}</p>@enderror
            <p>Tính theo ngày giao, giờ Việt Nam; chỉ đơn đang ở trạng thái “Đã giao”. Đơn hoàn bị loại. Đây là giá trị đơn hàng, chưa phải số tiền thực thu hoặc lợi nhuận.</p>
            <div class="grid gap-4 sm:grid-cols-3">
                @foreach(['count'=>'Số đơn đã giao','subtotal'=>'Tiền hàng','discount'=>'Tổng giảm giá','shipping'=>'Phí giao','total'=>'Tổng giá trị đã giao'] as $key=>$label)
                    <div class="rounded-xl border p-4">{{ $label }}: <strong>{{ number_format($report['finance'][$key],0,',','.') }}{{ $key==='count'?'':' đ' }}</strong></div>
                @endforeach
                <div class="rounded-xl border p-4">Đơn hoàn trong kỳ: <strong>{{ $report['returns'] }}</strong> (theo lịch sử hoàn)</div>
                <div class="rounded-xl border p-4">Lượt coupon tiêu thụ trong kỳ: <strong>{{ $report['coupon_uses'] }}</strong> (kể cả đơn hủy/hoàn sau xác nhận)</div>
            </div>
            <h3 class="font-semibold">Theo ngày giao</h3>
            <table class="w-full text-left"><thead><tr><th>Ngày</th><th>Số đơn</th><th>Giá trị</th></tr></thead><tbody>
                @forelse($report['daily'] as $row)<tr><td>{{ \Carbon\Carbon::parse($row->day)->format('d/m/Y') }}</td><td>{{ $row->count }}</td><td>{{ number_format($row->total,0,',','.') }} đ</td></tr>@empty<tr><td colspan="3">Chưa có đơn đã giao trong kỳ.</td></tr>@endforelse
            </tbody></table>
            <h3 class="font-semibold">10 SKU giao nhiều nhất</h3>
            <p class="text-sm">Cộng số lượng sau phân bổ lô; tiền hàng trước giảm giá/phí giao, không phải lợi nhuận.</p>
            <table class="w-full text-left"><thead><tr><th>SKU</th><th>Số lượng</th><th>Tiền hàng</th></tr></thead><tbody>
                @forelse($report['top'] as $row)<tr><td>{{ $row->sku }}</td><td>{{ $row->quantity }}</td><td>{{ number_format($row->amount,0,',','.') }} đ</td></tr>@empty<tr><td colspan="3">Chưa có dữ liệu.</td></tr>@endforelse
            </tbody></table>
        </section>
    @endif
    <a class="underline" href="{{ \App\Filament\Pages\Reports::getUrl() }}">Báo cáo và xuất CSV</a>
</x-filament-panels::page>
