<x-filament-panels::page>
    <p>CSV được xử lý bởi Horizon, tối đa 50.000 dòng và khoảng lọc 366 ngày. File riêng tư chỉ chủ yêu cầu tải được, trong 30 phút kể từ lúc hoàn tất.</p>
    <p>Ngày lọc: báo cáo đã giao theo ngày giao; đơn thường theo ngày tạo; coupon theo ngày tiêu thụ; các loại còn lại theo ngày ghi nhận. Không xuất giá vốn, giá nhập, điểm thưởng hay ghi chú nội bộ đơn.</p>
    <form wire:submit="createExport" class="space-y-4">
        <label class="block">Loại xuất <select class="rounded border" wire:model.live="data.type">@foreach($this->types() as $type=>$label)<option value="{{ $type }}">{{ $label }}</option>@endforeach</select></label>
        <div class="flex flex-wrap gap-4"><label>Từ ngày <input class="rounded border" type="date" wire:model="data.from" required></label><label>Đến ngày <input class="rounded border" type="date" wire:model="data.to" required></label></div>
        @if(in_array($data['type'],['orders','contacts']))
            <label class="block">Trạng thái đơn <select class="rounded border" wire:model="data.status"><option value="">Tất cả</option>@foreach(\App\Services\ReportService::STATUSES as $status=>$label)<option value="{{ $status }}">{{ $label }}</option>@endforeach</select></label>
        @endif
        @if(in_array($data['type'],['orders','contacts','delivered','inventory']))<label class="block">SKU chính xác (bỏ trống để lấy tất cả) <input class="rounded border" wire:model="data.sku" maxlength="80"></label>@endif
        @if($data['type']==='contacts')
            <label class="block">Mục đích xuất thông tin liên hệ <textarea class="rounded border" wire:model="data.reason" minlength="10" maxlength="500" required></textarea></label>
            <label class="block">Mật khẩu hiện tại <input class="rounded border" type="password" wire:model="data.password" autocomplete="current-password" required></label>
        @endif
        @foreach($errors->all() as $message)<p role="alert" class="text-danger-600">{{ $message }}</p>@endforeach
        <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="createExport">Tạo file CSV</x-filament::button>
    </form>
    <section wire:poll.5s class="space-y-3">
        <h2 class="font-semibold">Yêu cầu của bạn trong phiên đăng nhập</h2>
        @forelse($this->files() as $id=>$file)
            <div class="rounded border p-3">
                <span>{{ \App\Services\ReportExportService::TYPES[$file['type']] }} — {{ $file['filters']['from'] }} → {{ $file['filters']['to'] }}</span>
                @if($file['state']==='ready')
                    <a class="underline" href="{{ route('admin.reports.download',['export'=>$id]) }}">Tải {{ $file['rows'] }} dòng CSV</a>
                    <span>Hết hạn {{ \Carbon\Carbon::createFromTimestamp($file['expires'])->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y') }}</span>
                @elseif($file['state']==='failed')<span role="alert">Xuất thất bại. Chọn khoảng ngày nhỏ hơn; admin có thể xem lỗi tại Horizon.</span>
                @else<span>Đang chờ xử lý…</span>@endif
            </div>
        @empty<p>Chưa có file, file đã hết hạn hoặc bạn không còn quyền tải.</p>@endforelse
    </section>
</x-filament-panels::page>
