<x-filament-panels::page>
    @if(\App\Services\StoreOwnedWrites::enabled())<x-filament::section>Báo cáo lịch sử Origin, không phải doanh thu hoặc tồn hiện hành. Báo cáo vận hành nằm trong Store.</x-filament::section>@endif
    @include('filament.reports.styles')
    <div class="mya-reports">
        <header class="mya-reports__hero">
            <div class="mya-reports__hero-inner">
                <div>
                    <span class="mya-reports__eyebrow">Mya Cosmetics / Dữ liệu</span>
                    <h2>Báo cáo &amp; xuất CSV</h2>
                    <p>Chọn dữ liệu cần xem, giới hạn khoảng ngày rồi tải file riêng tư khi hệ thống xử lý xong.</p>
                </div>
                <a class="mya-reports__hero-link" href="{{ \App\Filament\Pages\Dashboard::getUrl() }}">← Về Tổng quan</a>
            </div>
        </header>

        <div class="mya-reports__quick-ranges" role="group" aria-label="Chọn nhanh khoảng ngày">
    <x-filament::button type="button" color="gray" wire:click="dateRange('today')" wire:loading.attr="disabled">Hôm nay</x-filament::button>
    <x-filament::button type="button" color="gray" wire:click="dateRange('week')" wire:loading.attr="disabled">7 ngày gần đây</x-filament::button>
    <x-filament::button type="button" color="gray" wire:click="dateRange('month')" wire:loading.attr="disabled">Tháng này</x-filament::button>
</div>
        <p>File CSV có thể mở bằng Excel. File được tạo ở phía sau; chỉ báo sẵn sàng khi đã tạo xong.</p>
        <div class="mya-reports__form-grid">
            <form wire:submit="createExport" class="mya-reports__panel mya-reports__form">
                <div class="mya-reports__form-step">
                    <div class="mya-reports__step-head"><span class="mya-reports__step-number">01</span> Chọn loại báo cáo</div>
                    <label class="mya-reports__field mya-reports__field--wide">Dữ liệu xuất
                        <select wire:model.live="data.type">@foreach($this->types() as $type=>$label)<option value="{{ $type }}">{{ $label }}</option>@endforeach</select>
                    </label>
                </div>
                <div class="mya-reports__divider"></div>
                <div class="mya-reports__form-step">
                    <div class="mya-reports__step-head"><span class="mya-reports__step-number">02</span> Giới hạn dữ liệu</div>
                    <div class="mya-reports__form-row">
                        <label class="mya-reports__field">Từ ngày<input type="date" wire:model="data.from" required></label>
                        <label class="mya-reports__field">Đến ngày<input type="date" wire:model="data.to" required></label>
                    </div>
                    @if(in_array($data['type'],['orders','contacts']))
                        <label class="mya-reports__field">Trạng thái đơn
                            <select wire:model="data.status"><option value="">Tất cả trạng thái</option>@foreach(\App\Services\ReportService::STATUSES as $status=>$label)<option value="{{ $status }}">{{ $label }}</option>@endforeach</select>
                        </label>
                    @endif
                    @if(in_array($data['type'],['orders','contacts','delivered','inventory']))
                        <label class="mya-reports__field">Mã hàng chính xác <span class="mya-reports__hint">Để trống nếu cần tất cả SKU</span><input wire:model="data.sku" maxlength="80" placeholder="Ví dụ: SERUM-30ML"></label>
                    @endif
                </div>
                @if($data['type']==='contacts')
                    <div class="mya-reports__divider"></div>
                    <div class="mya-reports__form-step">
                        <div class="mya-reports__step-head"><span class="mya-reports__step-number">03</span> Xác nhận xuất thông tin liên hệ</div>
                        <p class="mya-reports__hint">File này có tên, số điện thoại và địa chỉ khách. Chỉ admin được tạo; mục đích và lượt tải sẽ lưu vào nhật ký.</p>
                        <label class="mya-reports__field">Mục đích xuất<textarea wire:model="data.reason" minlength="10" maxlength="500" required placeholder="Ví dụ: đối soát các đơn cần giao trong tuần"></textarea></label>
                        <label class="mya-reports__field">Mật khẩu hiện tại<input type="password" wire:model="data.password" autocomplete="current-password" required></label>
                    </div>
                @endif
                @if($errors->any())<div class="mya-reports__error" role="alert">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
                <div><x-filament::button type="submit" wire:loading.attr="disabled" wire:target="createExport">Tạo báo cáo CSV</x-filament::button></div>
            </form>

            <aside class="mya-reports__panel mya-reports__aside" aria-label="Lưu ý khi xuất dữ liệu">
                <span class="mya-reports__eyebrow" style="color:var(--mya-rose)">File của bạn</span>
                <h2 class="mya-reports__card-title" style="margin-top:.55rem">Riêng tư &amp; có thời hạn</h2>
                <ul>
                    <li>Sau khi gửi yêu cầu, hệ thống tạo file ở phía sau. Danh sách bên dưới tự cập nhật khi file sẵn sàng.</li>
                    <li>Chỉ tài khoản yêu cầu còn quyền mới tải được.</li>
                    <li>File hết hạn sau 30 phút kể từ khi tạo xong.</li>
                    <li>Tối đa 50.000 dòng hoặc 50 MiB trong 366 ngày.</li>
                </ul>
                <div class="mya-reports__divider" style="margin:1rem 0"></div>
                <p class="mya-reports__hint">“Đơn đã giao” lọc theo ngày giao. Đơn thường lọc theo ngày tạo; coupon theo ngày dùng. Các loại khác theo ngày ghi nhận. File không có giá vốn, giá nhập, điểm thưởng hay ghi chú nội bộ.</p>
            </aside>
        </div>

        <section class="mya-reports__section" wire:poll.5s aria-labelledby="mya-files-heading">
            <div class="mya-reports__section-heading"><h2 id="mya-files-heading">File xuất gần đây</h2><p>Danh sách trong phiên đăng nhập của bạn</p></div>
            <div class="mya-reports__file-list">
                @forelse($this->files() as $id=>$file)
                    <div class="mya-reports__file">
                        <div class="mya-reports__file-info">
                            <strong>{{ \App\Services\ReportExportService::TYPES[$file['type']] }}</strong>
                            <small>{{ \Carbon\Carbon::parse($file['filters']['from'])->format('d/m/Y') }} → {{ \Carbon\Carbon::parse($file['filters']['to'])->format('d/m/Y') }}</small>
                            @if($file['state']==='ready')<small>Hết hạn {{ \Carbon\Carbon::createFromTimestamp($file['expires'])->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y') }}</small>@endif
                        </div>
                        @if($file['state']==='ready')
                            <a class="mya-reports__download" href="{{ route('admin.reports.download',['export'=>$id]) }}">Tải {{ number_format((int) $file['rows'],0,',','.') }} dòng CSV <span aria-hidden="true">↓</span></a>
                        @elseif($file['state']==='failed')<span class="mya-reports__pill mya-reports__pill--error" role="alert">Chưa tạo được file. Chọn lại loại báo cáo/khoảng ngày rồi bấm “Tạo báo cáo CSV” để tạo yêu cầu mới; xuất liên hệ vẫn cần xác nhận mật khẩu.</span>
                        @else<span class="mya-reports__pill">Đang xử lý…</span>@endif
                    </div>
                @empty
                    <div class="mya-reports__empty">Chưa có file nào trong phiên này. Chọn loại dữ liệu và bấm “Tạo báo cáo CSV” để bắt đầu.</div>
                @endforelse
            </div>
        </section>
    </div>
</x-filament-panels::page>
