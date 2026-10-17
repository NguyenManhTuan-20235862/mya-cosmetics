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
                    <h2>Tình hình cửa hàng</h2>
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

        <section class="mya-reports__section" aria-labelledby="mya-flow-heading">
            @php
                $flowPoints = $report['order_flow']['points'];
                $flowMax = max(1, collect($flowPoints)->flatMap(fn ($point) => [$point['new'], $point['confirmed'], $point['delivered'], $point['returned']])->max() ?? 0);
                $flowHasData = collect($flowPoints)->contains(fn ($point) => $point['new'] + $point['confirmed'] + $point['delivered'] + $point['returned'] > 0);
                $periodLabel = ['day' => 'ngày', 'week' => 'tuần', 'month' => 'tháng'][$report['order_flow']['unit']];
            @endphp
            <div class="mya-reports__section-heading"><h2 id="mya-flow-heading">Diễn biến đơn hàng</h2><p>Lượt chuyển trạng thái theo {{ $periodLabel }} · giờ Việt Nam</p></div>
            <div class="mya-reports__quick-ranges" role="group" aria-label="Chọn nhanh khoảng ngày">
    <x-filament::button type="button" color="gray" wire:click="dateRange('today')" wire:loading.attr="disabled">Hôm nay</x-filament::button>
    <x-filament::button type="button" color="gray" wire:click="dateRange('week')" wire:loading.attr="disabled">7 ngày gần đây</x-filament::button>
    <x-filament::button type="button" color="gray" wire:click="dateRange('month')" wire:loading.attr="disabled">Tháng này</x-filament::button>
</div>
            <form wire:submit="apply" class="mya-reports__filter" aria-describedby="mya-date-scope">
                <p id="mya-date-scope" class="mya-reports__hint mya-reports__filter-scope">Khoảng ngày áp dụng cho diễn biến đơn hàng và giá trị đơn đã giao. Số đơn theo trạng thái, kho và tư vấn luôn phản ánh hiện tại.</p>
                <label class="mya-reports__field mya-reports__field--date">Từ ngày<input type="date" wire:model="from" required></label>
                <label class="mya-reports__field mya-reports__field--date">Đến ngày<input type="date" wire:model="to" required></label>
                <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="apply">Xem biểu đồ</x-filament::button>
                @error('from')<span class="mya-reports__error" role="alert">{{ $message }}</span>@enderror
                @error('to')<span class="mya-reports__error" role="alert">{{ $message }}</span>@enderror
            </form>
            <div class="mya-reports__panel">
                <div class="mya-reports__chart-head"><h3 class="mya-reports__card-title">Đơn mới → xác nhận → giao → hoàn</h3><span class="mya-reports__hint">Cột cao nhất: {{ $flowMax }} lượt</span></div>
                <div class="mya-reports__legend" aria-hidden="true"><span class="mya-reports__legend-item"><i class="mya-reports__key--new"></i>Mới</span><span class="mya-reports__legend-item"><i class="mya-reports__key--confirmed"></i>Xác nhận</span><span class="mya-reports__legend-item"><i class="mya-reports__key--delivered"></i>Đã giao</span><span class="mya-reports__legend-item"><i class="mya-reports__key--returned"></i>Đã hoàn</span></div>
                @if(!$flowHasData)<div class="mya-reports__empty">Chưa có thay đổi trạng thái đơn trong khoảng ngày này.</div>
                @else
                    <div class="mya-reports__chart-scroll">
                        <div class="mya-reports__column-chart" style="--mya-chart-columns:{{ count($flowPoints) }};min-width:{{ max(640, count($flowPoints) * 44) }}px" aria-hidden="true">
                            @foreach($flowPoints as $point)
                                <div class="mya-reports__column-group">
                                    <div class="mya-reports__column-set">
                                        @foreach(['new' => 'Mới', 'confirmed' => 'Xác nhận', 'delivered' => 'Đã giao', 'returned' => 'Đã hoàn'] as $status => $label)
                                            <span class="mya-reports__column mya-reports__column--{{ $status }}" style="height:{{ round($point[$status] / $flowMax * 100, 1) }}%" title="{{ $point['label'] }} · {{ $label }}: {{ $point[$status] }}"></span>
                                        @endforeach
                                    </div>
                                    <span class="mya-reports__chart-tick">{{ $point['label'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <table class="mya-reports__sr-only"><caption>Lượt chuyển trạng thái đơn theo {{ $periodLabel }}</caption><thead><tr><th>Kỳ</th><th>Mới</th><th>Xác nhận</th><th>Đã giao</th><th>Đã hoàn</th></tr></thead><tbody>@foreach($flowPoints as $point)<tr><th>{{ $point['label'] }}</th><td>{{ $point['new'] }}</td><td>{{ $point['confirmed'] }}</td><td>{{ $point['delivered'] }}</td><td>{{ $point['returned'] }}</td></tr>@endforeach</tbody></table>
                @endif
                <p class="mya-reports__hint">Dựa trên lịch sử trạng thái; cùng một đơn có thể xuất hiện ở nhiều cột. Khi gộp theo tuần, nhãn là ngày thứ Hai và chỉ tính các ngày đã chọn.</p>
            </div>
        </section>

        <section class="mya-reports__section" aria-labelledby="mya-ops-heading">
            <div class="mya-reports__section-heading"><h2 id="mya-ops-heading">Kho &amp; tư vấn</h2><p>Cảnh báo vận hành trong quyền của bạn</p></div>
            <div class="mya-reports__grid mya-reports__grid--three">
                <a class="mya-reports__stat" href="{{ $stockUrl }}"><span class="mya-reports__stat-top"><span class="mya-reports__stat-label">SKU tồn thấp</span><span class="mya-reports__dot mya-reports__dot--amber" aria-hidden="true"></span></span><strong class="mya-reports__stat-value">{{ $report['low_stock'] }}</strong><span class="mya-reports__stat-foot">Xem cảnh báo kho ↗</span></a>
                <a class="mya-reports__stat" href="{{ $stockUrl }}"><span class="mya-reports__stat-top"><span class="mya-reports__stat-label">Lô gần / đã hết hạn</span><span class="mya-reports__dot mya-reports__dot--rose" aria-hidden="true"></span></span><strong class="mya-reports__stat-value">{{ $report['expiry'] }}</strong><span class="mya-reports__stat-foot">Kiểm tra hạn dùng ↗</span></a>
                <a class="mya-reports__stat" href="{{ $contactUrl }}?activeTab=pending"><span class="mya-reports__stat-top"><span class="mya-reports__stat-label">Tư vấn đang chờ</span><span class="mya-reports__dot mya-reports__dot--green" aria-hidden="true"></span></span><strong class="mya-reports__stat-value">{{ $report['contacts'] }}</strong><span class="mya-reports__stat-foot">Xem yêu cầu trong quyền ↗</span></a>
            </div>
            @php
                $stockChart = $report['stock_chart'];
                $expiryMax = max(1, $stockChart['expired'], $stockChart['expiring']);
            @endphp
            <div class="mya-reports__grid mya-reports__grid--two">
                <div class="mya-reports__panel">
                    <div class="mya-reports__chart-head"><h3 class="mya-reports__card-title">SKU tồn thấp nhất</h3><span class="mya-reports__hint">Còn bán được · ngưỡng {{ $stockChart['threshold'] }}</span></div>
                    @if(empty($stockChart['variants']))<div class="mya-reports__empty">Chưa có SKU nào dưới ngưỡng cảnh báo.</div>
                    @else
                        <div class="mya-reports__rank-chart">
                            @foreach($stockChart['variants'] as $variant)
                                <a class="mya-reports__rank-row" href="{{ $stockUrl }}" title="{{ $variant['sku'] }}: {{ $variant['quantity'] }} sản phẩm còn bán được">
                                    <span class="mya-reports__rank-name">{{ $variant['sku'] }}</span>
                                    <span class="mya-reports__rank-track"><span class="mya-reports__rank-fill mya-reports__rank-fill--amber" style="width:{{ round($variant['quantity'] / max(1, $stockChart['threshold']) * 100, 1) }}%"></span></span>
                                    <strong>{{ $variant['quantity'] }}</strong>
                                </a>
                            @endforeach
                        </div>
                    @endif
                    <p class="mya-reports__hint">Chỉ tính hàng còn hạn của SKU đang bán. SKU bằng 0 hiện thanh trống.</p>
                </div>
                <div class="mya-reports__panel">
                    <div class="mya-reports__chart-head"><h3 class="mya-reports__card-title">Lô hàng cần chú ý</h3><span class="mya-reports__hint">Số lô còn hàng · hiện tại</span></div>
                    @if($report['expiry'] === 0)<div class="mya-reports__empty">Chưa có lô nào gần hoặc đã hết hạn.</div>
                    @else
                        <div class="mya-reports__rank-chart mya-reports__rank-chart--expiry">
                            @foreach(['expired' => ['Đã hết hạn', 'rose'], 'expiring' => ['Sắp hết hạn', 'amber']] as $key => $info)
                                <a class="mya-reports__rank-row" href="{{ $stockUrl }}">
                                    <span class="mya-reports__rank-name">{{ $info[0] }}</span>
                                    <span class="mya-reports__rank-track"><span class="mya-reports__rank-fill mya-reports__rank-fill--{{ $info[1] }}" style="width:{{ round($stockChart[$key] / $expiryMax * 100, 1) }}%"></span></span>
                                    <strong>{{ $stockChart[$key] }}</strong>
                                </a>
                            @endforeach
                        </div>
                    @endif
                    <p class="mya-reports__hint">“Sắp hết hạn” theo số ngày cảnh báo trong Cài đặt cửa hàng; hàng đã hết hạn không tính vào tồn bán được.</p>
                </div>
            </div>
        </section>

        @if(isset($report['finance']))
            <section class="mya-reports__section" aria-labelledby="mya-finance-heading">
                <div class="mya-reports__section-heading"><h2 id="mya-finance-heading">Giá trị đơn đã giao</h2><p>Chỉ hiển thị cho admin</p></div>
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
                @php
                    $deliveryPoints = $report['delivery_trend']['points'];
                    $deliveryMax = max(1, collect($deliveryPoints)->max('value') ?? 0);
                    $deliveryWidth = max(640, count($deliveryPoints) * 44);
                    $deliveryCoordinates = [];
                    foreach ($deliveryPoints as $index => $point) {
                        $deliveryCoordinates[] = [
                            'x' => round(($index + .5) * $deliveryWidth / count($deliveryPoints), 1),
                            'y' => round(142 - $point['value'] / $deliveryMax * 122, 1),
                        ];
                    }
                    $deliveryLine = implode(' ', array_map(fn ($point) => $point['x'] . ',' . $point['y'], $deliveryCoordinates));
                @endphp
                <div class="mya-reports__panel">
                    <div class="mya-reports__chart-head"><h3 class="mya-reports__card-title">Giá trị đơn đã giao theo {{ $periodLabel }}</h3><span class="mya-reports__hint">Đơn hiện vẫn ở trạng thái “Đã giao”</span></div>
                    @if((int) $report['finance']['count'] === 0)<div class="mya-reports__empty">Chưa có đơn đã giao trong khoảng ngày này.</div>
                    @else
                        <div class="mya-reports__line-scale">Thang giá trị: 0 – {{ number_format($deliveryMax, 0, ',', '.') }} đ</div>
                        <div class="mya-reports__chart-scroll">
                            <div class="mya-reports__line-chart" style="width:{{ $deliveryWidth }}px">
                                <svg width="{{ $deliveryWidth }}" height="160" viewBox="0 0 {{ $deliveryWidth }} 160" aria-hidden="true" focusable="false">
                                    <line class="mya-reports__gridline" x1="0" y1="20" x2="{{ $deliveryWidth }}" y2="20" />
                                    <line class="mya-reports__gridline" x1="0" y1="81" x2="{{ $deliveryWidth }}" y2="81" />
                                    <line class="mya-reports__gridline" x1="0" y1="142" x2="{{ $deliveryWidth }}" y2="142" />
                                    <polygon class="mya-reports__area" points="{{ $deliveryCoordinates[0]['x'] }},142 {{ $deliveryLine }} {{ end($deliveryCoordinates)['x'] }},142" />
                                    <polyline class="mya-reports__line" points="{{ $deliveryLine }}" />
                                    @foreach($deliveryCoordinates as $index => $coordinate)
                                        <circle class="mya-reports__point" cx="{{ $coordinate['x'] }}" cy="{{ $coordinate['y'] }}" r="4"><title>{{ $deliveryPoints[$index]['label'] }}: {{ number_format($deliveryPoints[$index]['value'], 0, ',', '.') }} đ</title></circle>
                                    @endforeach
                                </svg>
                                <div class="mya-reports__line-labels" style="grid-template-columns:repeat({{ count($deliveryPoints) }},minmax(0,1fr))" aria-hidden="true">@foreach($deliveryPoints as $point)<span>{{ $point['label'] }}</span>@endforeach</div>
                            </div>
                        </div>
                        <table class="mya-reports__sr-only"><caption>Giá trị đơn đã giao theo {{ $periodLabel }}</caption><thead><tr><th>Kỳ</th><th>Giá trị đơn đã giao</th></tr></thead><tbody>@foreach($deliveryPoints as $point)<tr><th>{{ $point['label'] }}</th><td>{{ $point['value'] }} đồng</td></tr>@endforeach</tbody></table>
                    @endif
                    <p class="mya-reports__hint">Gộp theo ngày giao ở giờ Việt Nam. Đơn chuyển sang hoàn không còn góp vào biểu đồ này; đây không phải tiền thực thu.</p>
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
                        <div class="mya-reports__chart-head"><h3 class="mya-reports__card-title">10 SKU giao nhiều nhất</h3><span class="mya-reports__hint">Theo số lượng</span></div>
                        @if($report['top']->isEmpty())<div class="mya-reports__empty">Chưa có dữ liệu sản phẩm trong kỳ.</div>
                        @else
                        <div class="mya-reports__rank-chart" aria-hidden="true">
                            @foreach($report['top'] as $row)
                                <div class="mya-reports__rank-row" title="{{ $row->sku }}: {{ $row->quantity }} sản phẩm đã giao">
                                    <span class="mya-reports__rank-name">{{ $row->sku }}</span>
                                    <span class="mya-reports__rank-track"><span class="mya-reports__rank-fill" style="width:{{ round((int) $row->quantity / max(1, (int) $report['top']->max('quantity')) * 100, 1) }}%"></span></span>
                                    <strong>{{ number_format((int) $row->quantity, 0, ',', '.') }}</strong>
                                </div>
                            @endforeach
                        </div>
                        <div class="mya-reports__table-wrap"><table class="mya-reports__table"><thead><tr><th>SKU</th><th>Số lượng</th><th>Tiền hàng</th></tr></thead><tbody>
                            @foreach($report['top'] as $row)<tr><td>{{ $row->sku }}</td><td>{{ number_format((int) $row->quantity, 0, ',', '.') }}</td><td>{{ number_format((int) $row->amount, 0, ',', '.') }} đ</td></tr>@endforeach
                        </tbody></table></div>@endif
                    </div>
                </div>
                <p class="mya-reports__hint">Đây là giá trị đơn hàng, chưa phải tiền thực thu hoặc lợi nhuận. Số lượng SKU được cộng sau khi tách hàng theo lô.</p>
            </section>
        @endif
    </div>
</x-filament-panels::page>
