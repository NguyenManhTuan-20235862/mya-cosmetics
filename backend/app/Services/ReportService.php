<?php
namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB, Validator};

class ReportService
{
    public const STATUSES = ['new'=>'Mới', 'confirmed'=>'Đã xác nhận', 'packing'=>'Đang đóng gói', 'shipping'=>'Đang giao', 'delivered'=>'Đã giao', 'cancelled'=>'Đã hủy', 'returned'=>'Đã hoàn'];

    public function actor(User $actor): User
    {
        $fresh = User::find($actor->id);
        abort_unless($fresh?->isBackoffice(), 403);
        return $fresh;
    }

    public function filters(array $input): array
    {
        $data = Validator::make($input, [
            'from'=>['required','date_format:Y-m-d'], 'to'=>['required','date_format:Y-m-d','after_or_equal:from'],
            'status'=>['nullable', \Illuminate\Validation\Rule::in(array_keys(self::STATUSES))],
            'sku'=>['nullable','string','max:80'],
        ])->validate();
        $start = CarbonImmutable::parse($data['from'], 'Asia/Ho_Chi_Minh')->startOfDay();
        $end = CarbonImmutable::parse($data['to'], 'Asia/Ho_Chi_Minh')->addDay()->startOfDay();
        if ($start->diffInDays($end) > 366) {
            throw \Illuminate\Validation\ValidationException::withMessages(['to'=>'Chọn tối đa 366 ngày cho mỗi báo cáo.']);
        }
        return ['from'=>$data['from'], 'to'=>$data['to'], 'start'=>$start->utc(), 'end'=>$end->utc(),
            'status'=>$data['status'] ?? null, 'sku'=>trim($data['sku'] ?? '')];
    }

    public function dashboard(User $actor, array $input): array
    {
        $actor = $this->actor($actor); $f = $this->filters($input);
        // Operational counts describe the current backlog, independent of the financial date range.
        $counts = DB::table('orders')->selectRaw('status, COUNT(*) AS count')->groupBy('status')->pluck('count','status')->all();
        $contacts = DB::table('contact_messages')->whereIn('status',['new','in_progress']);
        if (!$actor->isAdmin()) { $contacts->where(fn($q)=>$q->where('assigned_to',$actor->id)->orWhere(fn($q)=>$q->whereNull('assigned_to')->where('status','new'))); }
        $settings = app(SettingsService::class)->read();
        $low = InventoryAlerts::variants()->whereRaw('COALESCE((SELECT SUM(quantity) FROM inventory_batches WHERE variant_id=product_variants.id AND expiry_date >= ? AND quantity > 0),0) <= ?', [InventoryAlerts::today(),$settings['low_stock_threshold']])->count();
        $result = ['counts'=>$counts, 'contacts'=>$contacts->count(), 'low_stock'=>$low, 'expiry'=>InventoryAlerts::batches()->count()];
        if (!$actor->isAdmin()) { return $result; } // No financial query or financial DTO for staff.
        $delivered = DB::table('orders')->where('status','delivered')->where('delivered_at','>=',$f['start'])->where('delivered_at','<',$f['end']);
        $result['finance'] = (array) (clone $delivered)->selectRaw('COUNT(*) AS count, COALESCE(SUM(subtotal),0) AS subtotal, COALESCE(SUM(discount_amount),0) AS discount, COALESCE(SUM(shipping_fee),0) AS shipping, COALESCE(SUM(total),0) AS total')->first();
        $result['daily'] = (clone $delivered)->selectRaw("(delivered_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date AS day, COUNT(*) AS count, SUM(total) AS total")->groupByRaw("(delivered_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date")->orderBy('day')->get();
        $result['top'] = DB::table('order_items as i')->join('orders as o','o.id','=','i.order_id')
            ->where('o.status','delivered')->where('o.delivered_at','>=',$f['start'])->where('o.delivered_at','<',$f['end'])
            ->selectRaw('i.variant_id, i.sku, SUM(i.quantity) AS quantity, SUM(i.line_total) AS amount')->groupBy('i.variant_id','i.sku')->orderByDesc('quantity')->orderBy('i.sku')->limit(10)->get();
        $result['returns'] = DB::table('order_status_history')->where('status','returned')->where('created_at','>=',$f['start'])->where('created_at','<',$f['end'])->distinct()->count('order_id');
        $result['coupon_uses'] = DB::table('coupon_usages')->where('used_at','>=',$f['start'])->where('used_at','<',$f['end'])->count();
        return $result;
    }
}
