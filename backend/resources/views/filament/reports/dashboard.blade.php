<x-filament-panels::page>
    @include('filament.reports.styles')
    @php
        $report = $this->report();
        $orderUrl = \App\Filament\Resources\OrderResource::getUrl();
        $stockUrl = \App\Filament\Pages\StockAlerts::getUrl();
        $contactUrl = \App\Filament\Resources\ContactMessageResource::getUrl();
    @endphp
    <div class="mya-reports">
        <header class="mya-reports__hero">
            <div class="mya-reports__hero-inner">
                <div>
                    <span class="mya-reports__eyebrow">Mya Cosmetics / Quản trị</span>
                    <h1>Tình hình cửa hàng</h1>
                    <p>Những việc đang chờ xử lý và giá trị đơn đã giao, gói gọn trong một nơi.</p>
                </div>
                <a class="mya-reports__hero-link" href="{{ \App\Filament\Pages\Reports::getUrl() }}">Báo cáo &amp; xuất CSV <span aria-hidden="true">↗</span></a>
            </div>
        </header>

        <section class="mya-reports__section" aria-labelledby="mya-orders-heading">
            <div class="mya-reports__section-heading">
                <h2 id="mya-orders-heading">Đơn hàng cần xử lý</h2>
                <p>Số lượng theo trạng thái hiện tại · chọn thẻ để mở danh sách</p>
            </div>
            <div class="mya-reports__grid">
                @foreach(['new'=>['Mới','Chờ xác nhận','mya-reports__dot--rose'], 'confirmed'=>['Đã xác nhận','Chờ đóng gói','mya-reports__dot--amber'], 'packing'=>['Đang đóng gói','Chuẩn bị giao','mya-reports__dot--amber'], 'shipping'=>['Đang giao','Theo dõi vận chuyển','mya-reports__dot--green']] as $status=>$info)
                    <a class="mya-reports__stat" href="{{ $orderUrl }}?activeTab={{ $status }}">
                        <span class="mya-reports__stat-top"><span class="mya-reports__stat-label">{{ $info[0] }}</span><span class="mya-reports__dot {{ $info[2] }}" aria-hidden="true"></span></span>
                        <strong class="mya-reports__stat-value">{{ number_format((int) ($report['counts'][$status] ?? 0), 0, ',', '.') }}</strong>
                        <span class="mya-reports__stat-foot">{{ $info[1] }} <span aria-hidden="true">↗</span></span>
                    </a>
                @endforeach
            </div>
            <div class="mya-reports__grid mya-reports__grid--two">
                <div class="mya-reports__card">
                    <h3 class="mya-reports__card-title">Trạng thái khác</h3>
                    <div class="mya-reports__status-list">
                        @foreach(['delivered','cancelled','returned'] as $status)
                            <a href="{{ $orderUrl }}?activeTab={{ $status }}"><span>{{ \App\Services\ReportService::STATUSES[$status] }}</span><strong>{{ number_format((int) ($report['counts'][$status] ?? 0), 0, ',', '.') }}</strong></a>
                        @endforeach
                    </div>
                </div>
                <div class="mya-reports__card">
                    <h3 class="mya-reports__card-title">Lưu ý khi xử lý đơn</h3>
                    <p class="mya-reports__hint">Đơn mới chưa giữ hàng. Khi xác nhận, hệ thống sẽ kiểm tra tồn còn hạn và phân bổ hàng theo lô.</p>
                </div>
            </div>
        </section>

        <section class="mya-reports__section" aria-labelledby="mya-ops-heading">
            <div class="mya-reports__section-heading"><h2 id="mya-ops-heading">Kho &amp; tư vấn</h2><p>Cảnh báo vận hành trong quyền của bạn</p></div>
            <div class="mya-reports__grid mya-reports__grid--three">
                <a class="mya-reports__stat" href="{{ $stockUrl }}"><span class="mya-reports__stat-top"><span class="mya-reports__stat-label">SKU tồn thấp</span><span class="mya-reports__dot mya-reports__dot--amber" aria-hidden="true"></span></span><strong class="mya-reports__stat-value">{{ $report['low_stock'] }}</strong><span class="mya-reports__stat-foot">Xem cảnh báo kho ↗</span></a>
                <a class="mya-reports__stat" href="{{ $stockUrl }}"><span class="mya-reports__stat-top"><span class="mya-reports__stat-label">Lô gần / đã hết hạn</span><span class="mya-reports__dot mya-reports__dot--rose" aria-hidden="true"></span></span><strong class="mya-reports__stat-value">{{ $report['expiry'] }}</strong><span class="mya-reports__stat-foot">Kiểm tra hạn dùng ↗</span></a>
                <a class="mya-reports__stat" href="{{ $contactUrl }}?activeTab=pending"><span class="mya-reports__stat-top"><span class="mya-reports__stat-label">Tư vấn đang chờ</span><span class="mya-reports__dot mya-reports__dot--green" aria-hidden="true"></span></span><strong class="mya-reports__stat-value">{{ $report['contacts'] }}</strong><span class="mya-reports__stat-foot">Xem yêu cầu trong quyền ↗</span></a>
            </div>
        </section>

        @if(isset($report['finance']))
            <section class="mya-reports__section" aria-labelledby="mya-finance-heading">
                <div class="mya-reports__section-heading"><h2 id="mya-finance-heading">Giá trị đơn đã giao</h2><p>Chỉ hiển thị cho admin</p></div>
                <form wire:submit="apply" class="mya-reports__filter">
                    <label class="mya-reports__field mya-reports__field--date">Từ ngày<input type="date" wire:model="from" required></label>
                    <label class="mya-reports__field mya-reports__field--date">Đến ngày<input type="date" wire:model="to" required></label>
                    <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="apply">Xem báo cáo</x-filament::button>
                    @error('from')<span class="mya-reports__error" role="alert">{{ $message }}</span>@enderror
                    @error('to')<span class="mya-reports__error" role="alert">{{ $message }}</span>@enderror
                </form>
                <div class="mya-reports__grid mya-reports__grid--two">
                    <div class="mya-reports__finance">
                        <span class="mya-reports__eyebrow">Tổng giá trị đã giao</span>
                        <strong class="mya-reports__stat-value">{{ number_format((int) $report['finance']['total'], 0, ',', '.') }} đ</strong>
                        <p>Tính theo ngày giao, giờ Việt Nam. Chỉ đơn vẫn ở trạng thái “Đã giao”; đơn hoàn không góp vào tổng này.</p>
                    </div>
                    <div class="mya-reports__grid mya-reports__grid--two">
                        @foreach(['count'=>'Số đơn đã giao','subtotal'=>'Tiền hàng','discount'=>'Tổng giảm giá','shipping'=>'Phí giao'] as $key=>$label)
                            <div class="mya-reports__stat"><span class="mya-reports__stat-label">{{ $label }}</span><strong class="mya-reports__stat-value">{{ number_format((int) $report['finance'][$key], 0, ',', '.') }}{{ $key==='count'?'':' đ' }}</strong></div>
                        @endforeach
                    </div>
                </div>
                <div class="mya-reports__grid mya-reports__grid--two">
                    <div class="mya-reports__card"><span class="mya-reports__pill">{{ $report['returns'] }} đơn hoàn trong kỳ</span><p class="mya-reports__hint" style="margin-top:.65rem">Đếm theo lịch sử chuyển sang trạng thái hoàn.</p></div>
                    <div class="mya-reports__card"><span class="mya-reports__pill">{{ $report['coupon_uses'] }} lượt coupon đã dùng</span><p class="mya-reports__hint" style="margin-top:.65rem">Vẫn tính lượt của đơn hủy hoặc hoàn sau xác nhận.</p></div>
                </div>
                <div class="mya-reports__grid mya-reports__grid--two">
                    <div class="mya-reports__panel">
                        <h3 class="mya-reports__card-title">Theo ngày giao</h3>
                        @if($report['daily']->isEmpty())<div class="mya-reports__empty">Chưa có đơn đã giao trong kỳ.</div>
                        @else<div class="mya-reports__table-wrap"><table class="mya-reports__table"><thead><tr><th>Ngày</th><th>Số đơn</th><th>Giá trị</th></tr></thead><tbody>
                            @foreach($report['daily'] as $row)<tr><td>{{ \Carbon\Carbon::parse($row->day)->format('d/m/Y') }}<span class="mya-reports__bar" aria-hidden="true"><span class="mya-reports__bar-fill" style="width:{{ round((int) $row->total / max(1, (int) $report['daily']->max('total')) * 100) }}%"></span></span></td><td>{{ $row->count }}</td><td>{{ number_format((int) $row->total, 0, ',', '.') }} đ</td></tr>@endforeach
                        </tbody></table></div>@endif
                    </div>
                    <div class="mya-reports__panel">
                        <h3 class="mya-reports__card-title">10 SKU giao nhiều nhất</h3>
                        @if($report['top']->isEmpty())<div class="mya-reports__empty">Chưa có dữ liệu sản phẩm trong kỳ.</div>
                        @else<div class="mya-reports__table-wrap"><table class="mya-reports__table"><thead><tr><th>SKU</th><th>Số lượng</th><th>Tiền hàng</th></tr></thead><tbody>
                            @foreach($report['top'] as $row)<tr><td>{{ $row->sku }}<span class="mya-reports__bar" aria-hidden="true"><span class="mya-reports__bar-fill" style="width:{{ round((int) $row->quantity / max(1, (int) $report['top']->max('quantity')) * 100) }}%"></span></span></td><td>{{ number_format((int) $row->quantity, 0, ',', '.') }}</td><td>{{ number_format((int) $row->amount, 0, ',', '.') }} đ</td></tr>@endforeach
                        </tbody></table></div>@endif
                    </div>
                </div>
                <p class="mya-reports__hint">Đây là giá trị đơn hàng, chưa phải tiền thực thu hoặc lợi nhuận. Số lượng SKU được cộng sau khi tách hàng theo lô.</p>
            </section>
        @endif
    </div>
</x-filament-panels::page>
