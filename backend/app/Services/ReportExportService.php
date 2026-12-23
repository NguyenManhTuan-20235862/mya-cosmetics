<?php
namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\{Cache, DB, Hash, Storage, Validator};
use Illuminate\Support\Str;

class ReportExportService
{
    public const TYPES = ['delivered'=>'Đơn đã giao (giá trị theo ngày giao)', 'orders'=>'Đơn hàng (không thông tin liên hệ)', 'contacts'=>'Đơn hàng kèm thông tin người nhận',
        'inventory'=>'Lịch sử kho vận hành', 'reviews'=>'Đánh giá', 'coupons'=>'Lượt sử dụng coupon', 'audit'=>'Nhật ký quản trị'];
    public const MAX_ROWS = 50000;
    public const TTL = 1800;

    public function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        if (config('filesystems.disks.private_exports.bucket') === config('filesystems.disks.s3.bucket')) {
            throw new \RuntimeException('Configure a separate private AWS_EXPORT_BUCKET for admin exports.');
        }
        return Storage::disk('private_exports');
    }

    public function authorize(User $actor, string $type): User
    {
        $actor = app(ReportService::class)->actor($actor);
        abort_unless(isset(self::TYPES[$type]) && ($actor->isAdmin() || $type === 'inventory'),403);
        return $actor;
    }

    public function request(User $actor, string $type, array $input, ?string $reason = null, ?string $password = null): string
    {
        $actor = $this->authorize($actor,$type); $f = app(ReportService::class)->filters($input);
        $this->disk(); // Fail before queueing when the private production bucket is not configured.
        if ($type === 'contacts') {
            Validator::make(['reason'=>$reason],['reason'=>['required','string','min:10','max:500']])->validate();
            if (!Hash::check($password ?? '',$actor->password)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['password'=>'Mật khẩu hiện tại không đúng.']);
            }
        }
        $lock = Cache::lock('report-export-request:'.$actor->id,5);
        if (!$lock->get()) { throw \Illuminate\Validation\ValidationException::withMessages(['type'=>'Vui lòng chờ vài giây trước khi xuất tiếp.']); }
        try {
            $id = (string) Str::uuid();
            $meta = ['owner'=>$actor->id, 'type'=>$type, 'filters'=>array_intersect_key($f,array_flip(['from','to','status','sku'])),
                'state'=>'queued', 'expires'=>now()->addDay()->timestamp];
            // Purpose is stored in the admin-only audit; neither password nor PII enters the job or cache.
            app(AuditService::class)->record($actor,'report.requested',$actor,['scope'=>$id,'fields'=>['type'=>$type,'filters'=>$meta['filters']], 'reason'=>$type==='contacts' ? $reason : null]);
            Cache::put('report-export:'.$id,$meta,86400);
            \App\Jobs\BuildReportExport::dispatch($id)->afterCommit();
            return $id;
        } finally { $lock->release(); }
    }

    public function metadata(User $actor, string $id): array
    {
        $meta = Cache::get('report-export:'.$id);
        abort_unless($meta && (int)$meta['owner']===$actor->id && $meta['expires'] > now()->timestamp,404);
        $this->authorize($actor,$meta['type']);
        return $meta;
    }

    public static function cell(mixed $value): string|int
    {
        if (is_int($value)) { return $value; }
        $text = (string)($value ?? '');
        // Includes whitespace/control characters before spreadsheet formula prefixes.
        return preg_match('/^[\s\x00-\x1f]*[=+\-@]/u',$text) ? "'".$text : $text;
    }

    public function rows(string $type, array $input): \Generator
    {
        $f=app(ReportService::class)->filters($input);
        if (in_array($type,['orders','contacts','delivered'],true)) {
            $columns=['id','order_code','status','subtotal','discount_amount','shipping_fee','shipping_fee_status','total','coupon_code','created_at','delivered_at'];
            if ($type==='contacts') { $columns=array_merge($columns,['receiver_name','receiver_phone','receiver_email','shipping_address']); }
            $q=DB::table('orders')->select($columns); $date=$type==='delivered'?'delivered_at':'created_at';
            if ($type==='delivered') { $q->where('status','delivered'); }
            if ($type!=='delivered' && $f['status']) { $q->where('status',$f['status']); }
            if ($f['sku']) { $q->whereExists(fn($q)=>$q->selectRaw('1')->from('order_items')->whereColumn('order_id','orders.id')->where('sku',$f['sku'])); }
            yield $type==='contacts' ? ['Mã đơn','Trạng thái','Tiền hàng','Giảm giá','Phí giao','Trạng thái phí giao','Tổng (dự kiến nếu chưa chốt phí)','Coupon','Tạo lúc','Giao lúc','Người nhận','Điện thoại','Email','Địa chỉ'] : ['Mã đơn','Trạng thái','Tiền hàng','Giảm giá','Phí giao','Trạng thái phí giao','Tổng (dự kiến nếu chưa chốt phí)','Coupon','Tạo lúc','Giao lúc'];
        } elseif ($type==='inventory') {
            $q=DB::table('inventory_movements as m')->join('inventory_batches as b','b.id','=','m.batch_id')->join('product_variants as v','v.id','=','b.variant_id')
                ->select(['m.id','v.sku','b.batch_code','m.change_qty','m.reason','m.order_id','m.created_at']); $date='m.created_at';
            if ($f['sku']) { $q->where('v.sku',$f['sku']); }
            yield ['SKU','Lô','Thay đổi số lượng','Lý do','ID đơn','Thời điểm'];
        } elseif ($type==='reviews') {
            $q=DB::table('reviews')->select(['id','product_id',DB::raw('coalesce(order_id,store_order_id) as order_id'),'rating','content','admin_reply','is_approved','created_at']);$date='created_at';
            yield ['ID','ID sản phẩm','ID đơn','Số sao','Nội dung','Phản hồi','Đã duyệt','Thời điểm'];
        } elseif ($type==='coupons') {
            $q=DB::table('coupon_usages as u')->join('orders as o','o.id','=','u.order_id')
                ->select(['u.id','o.order_code','o.coupon_code','o.status','o.discount_amount','u.used_at']);$date='u.used_at';
            yield ['ID lượt','Mã đơn','Coupon','Trạng thái hiện tại','Giảm giá đã lưu trên đơn','Dùng lúc'];
        } else {
            abort_unless($type==='audit',403);
            $q=DB::table('audit_logs')->select(['id','user_id','action','entity','entity_id','changes','created_at']);$date='created_at';
            yield ['ID','ID nhân viên','Thao tác','Bảng','ID bản ghi','Thay đổi','Thời điểm'];
        }
        $q->where($date,'>=',$f['start'])->where($date,'<',$f['end']);
        $key= match($type) {'inventory'=>'m.id','coupons'=>'u.id', default=>'id'};
        $count=0;
        foreach ($q->orderBy($key)->lazy(500) as $row) {
            if (++$count > self::MAX_ROWS) { throw new \RuntimeException('Export row limit exceeded.'); }
            if (in_array($type,['orders','contacts','delivered'],true)) {
                $cells=[$row->order_code,ReportService::STATUSES[$row->status],(int)$row->subtotal,(int)$row->discount_amount,($row->shipping_fee_status==='pending' ? '' : (int)$row->shipping_fee),($row->shipping_fee_status==='pending' ? 'Chưa chốt' : 'Đã chốt'),(int)$row->total,$row->coupon_code,$this->date($row->created_at),$this->date($row->delivered_at)];
                if ($type==='contacts') { $address=json_decode($row->shipping_address,true);$cells=array_merge($cells,[$row->receiver_name,$row->receiver_phone,$row->receiver_email,implode(', ',array_filter([$address['street']??null,$address['ward']??null,$address['district']??null,$address['province']??null]))]); }
            } elseif ($type==='inventory') { $cells=[$row->sku,$row->batch_code,(int)$row->change_qty,$row->reason,$row->order_id,$this->date($row->created_at)]; }
            elseif ($type==='reviews') { $cells=[$row->id,$row->product_id,$row->order_id,(int)$row->rating,$row->content,$row->admin_reply,$row->is_approved?'Có':'Không',$this->date($row->created_at)]; }
            elseif ($type==='coupons') { $cells=[$row->id,$row->order_code,$row->coupon_code,ReportService::STATUSES[$row->status],(int)$row->discount_amount,$this->date($row->used_at)]; }
            else { $cells=[$row->id,$row->user_id,$row->action,$row->entity,$row->entity_id,$row->changes,$this->date($row->created_at)]; }
            yield array_map(self::cell(...),$cells);
        }
    }

    private function date(?string $value): string
    {
        return $value ? \Carbon\CarbonImmutable::parse($value)->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s') : '';
    }

    public function build(string $id): void
    {
        $lock=Cache::lock('report-export-build:'.$id,120);
        if (!$lock->get()) { throw new \RuntimeException('Export is already being generated.'); }
        $handle=null;
        try {
            $meta=Cache::get('report-export:'.$id);
            if (!$meta || $meta['state']==='ready' || $meta['expires']<=now()->timestamp) { return; }
            $actor=User::findOrFail($meta['owner']); $this->authorize($actor,$meta['type']);
            $handle=tmpfile(); if (!$handle) { throw new \RuntimeException('Cannot create export stream.'); }
            fwrite($handle,"\xEF\xBB\xBF");$count=-1;
            foreach ($this->rows($meta['type'],$meta['filters']) as $row) {
                fputcsv($handle,$row,',','"',''); ++$count;
                if (ftell($handle)>50*1024*1024) { throw new \RuntimeException('Export file exceeds 50 MiB.'); }
            }
            $this->authorize($actor,$meta['type']); // Recheck after a potentially long export.
            rewind($handle); $path='exports/'.$id.'.csv';
            $this->disk()->put($path,$handle,['visibility'=>'private','ContentType'=>'text/csv; charset=UTF-8']);
            $meta=array_merge($meta,['state'=>'ready','path'=>$path,'rows'=>$count,'expires'=>now()->addSeconds(self::TTL)->timestamp]);
            Cache::put('report-export:'.$id,$meta,self::TTL);
            app(AuditService::class)->record($actor,'report.ready',$actor,['scope'=>$id,'fields'=>['type'=>$meta['type'],'rows'=>$count]]);
            \App\Jobs\DeleteReportExport::dispatch($id)->delay(now()->addSeconds(self::TTL));
        } catch (\Throwable $error) {
            $this->disk()->delete('exports/'.$id.'.csv');
            if (isset($meta) && is_array($meta)) { $meta['state']='failed';Cache::put('report-export:'.$id,$meta,3600); }
            throw $error;
        } finally { if (is_resource($handle)) { fclose($handle); } $lock->release(); }
    }
}
