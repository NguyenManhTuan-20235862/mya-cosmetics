<?php
// Mutating checks are allowed ONLY in the uniquely named temporary test DB.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\InventoryBatch;
use App\Models\Product;
use App\Services\InventoryService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

function ensure(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
function rejectsWrite(string $label, callable $operation, string $state): void {
    DB::beginTransaction();
    try {
        $operation();
    } catch (QueryException $exception) {
        DB::rollBack();
        ensure(($exception->errorInfo[0] ?? null) === $state, "Wrong SQLSTATE: $label");
        $GLOBALS['rejected']++;
        return;
    } catch (Throwable $exception) {
        DB::rollBack();
        throw $exception;
    }
    DB::rollBack();
    throw new RuntimeException("Invalid write accepted: $label");
}

try {
    ensure((bool) preg_match('/^mya_schema_check_[a-f0-9]{32}$/D', DB::connection()->getDatabaseName()), 'Run this tool through scripts/verify-database.ps1, not on the application DB.');
    DB::statement("SET statement_timeout = '30s'");
    DB::statement("SET lock_timeout = '20s'");
    if (($argv[1] ?? '') === 'worker') {
        [$mode, $batchId, $name, $delta] = array_slice($argv, 1);
        DB::select("SELECT set_config('application_name', ?, false)", [$name]);
        $batch = InventoryBatch::findOrFail($batchId);
        try {
            app(InventoryService::class)->move($batch, (int) $delta, 'export', 'Concurrent integrity check', null);
            echo "COMMITTED\n";
        } catch (ValidationException) {
            echo "REJECTED\n";
        }
        exit(0);
    }
    $rejected = 0;
    DB::beginTransaction();
    try {
        $brand = DB::table('brands')->insertGetId(['name'=>'Integrity brand','slug'=>'integrity-brand']);
        $category = DB::table('categories')->insertGetId(['name'=>'Integrity category','slug'=>'integrity-category']);
        $product = DB::table('products')->insertGetId(['name'=>'Integrity product','slug'=>'integrity-product','brand_id'=>$brand,'category_id'=>$category]);
        $variantData = ['product_id'=>$product,'sku'=>'INTEGRITY-SKU','name'=>'Default','price'=>100000];
        $variant = DB::table('product_variants')->insertGetId($variantData);
        $batchData = ['variant_id'=>$variant,'batch_code'=>'INTEGRITY-BATCH','quantity'=>5,'expiry_date'=>'2028-01-01'];
        $batch = DB::table('inventory_batches')->insertGetId($batchData);
        $user = DB::table('users')->insertGetId(['name'=>'Test user','email'=>'integrity@example.test','password'=>'temporary-unused','role'=>'staff']);
        $movement = DB::table('inventory_movements')->insertGetId(['batch_id'=>$batch,'change_qty'=>5,'reason'=>'import','created_by'=>$user,'operation_key'=>'integrity-import']);
        $message = DB::table('contact_messages')->insertGetId(['name'=>'Test','email'=>'test@example.test','message'=>'Test','product_id'=>$product,'variant_id'=>$variant,'user_id'=>$user,'assigned_to'=>$user]);
        $image = DB::table('product_images')->insertGetId(['product_id'=>$product,'variant_id'=>$variant,'storage_path'=>'products/integrity.png']);
        $post = DB::table('posts')->insertGetId(['title'=>'Test','slug'=>'integrity-post','content'=>'Test','author_id'=>$user]);
        $audit = DB::table('audit_logs')->insertGetId(['user_id'=>$user,'action'=>'test','entity'=>'test','entity_id'=>'test']);
        $banner = DB::table('banners')->insertGetId(['image_path'=>'banners/test.png']);
        $missingUuid = '00000000-0000-4000-8000-000000000000';
        $cases = [
            ['brand name duplicate',fn()=>DB::table('brands')->insert(['name'=>'Integrity brand','slug'=>'another']), '23505'],
            ['brand slug duplicate',fn()=>DB::table('brands')->insert(['name'=>'Another','slug'=>'integrity-brand']), '23505'],
            ['category slug duplicate',fn()=>DB::table('categories')->insert(['name'=>'Another','slug'=>'integrity-category']), '23505'],
            ['product slug duplicate',fn()=>DB::table('products')->insert(['name'=>'Another','slug'=>'integrity-product']), '23505'],
            ['SKU duplicate',fn()=>DB::table('product_variants')->insert($variantData), '23505'],
            ['batch code duplicate per SKU',fn()=>DB::table('inventory_batches')->insert($batchData), '23505'],
            ['post slug duplicate',fn()=>DB::table('posts')->insert(['title'=>'Other','slug'=>'integrity-post','content'=>'Test']), '23505'],
            ['category self parent',fn()=>DB::table('categories')->where('id',$category)->update(['parent_id'=>$category]), '23514'],
            ['category negative order',fn()=>DB::table('categories')->where('id',$category)->update(['sort_order'=>-1]), '23514'],
            ['image negative order',fn()=>DB::table('product_images')->where('id',$image)->update(['sort_order'=>-1]), '23514'],
            ['negative cost',fn()=>DB::table('product_variants')->where('id',$variant)->update(['cost_price'=>-1]), '23514'],
            ['negative weight',fn()=>DB::table('product_variants')->where('id',$variant)->update(['weight_gram'=>-1]), '23514'],
            ['price overflow',fn()=>DB::table('product_variants')->where('id',$variant)->update(['price'=>1000000000000]), '22003'],
            ['JSON product must be object',fn()=>DB::table('products')->where('id',$product)->update(['attributes'=>'[]']), '23514'],
            ['JSON variant must be object',fn()=>DB::table('product_variants')->where('id',$variant)->update(['option_values'=>'[]']), '23514'],
            ['negative import price',fn()=>DB::table('inventory_batches')->where('id',$batch)->update(['import_price'=>-1]), '23514'],
            ['required expiry date',fn()=>DB::table('inventory_batches')->where('id',$batch)->update(['expiry_date'=>null]), '23502'],
            ['zero movement',fn()=>DB::table('inventory_movements')->insert(['batch_id'=>$batch,'change_qty'=>0,'reason'=>'adjust','operation_key'=>'invalid-move']), '23514'],
            ['unknown reason',fn()=>DB::table('inventory_movements')->insert(['batch_id'=>$batch,'change_qty'=>1,'reason'=>'unknown','operation_key'=>'invalid-move']), '23514'],
            ['negative import',fn()=>DB::table('inventory_movements')->insert(['batch_id'=>$batch,'change_qty'=>-1,'reason'=>'import','operation_key'=>'invalid-move']), '23514'],
            ['negative return',fn()=>DB::table('inventory_movements')->insert(['batch_id'=>$batch,'change_qty'=>-1,'reason'=>'return','operation_key'=>'invalid-move']), '23514'],
            ['positive export',fn()=>DB::table('inventory_movements')->insert(['batch_id'=>$batch,'change_qty'=>1,'reason'=>'export','operation_key'=>'invalid-move']), '23514'],
            ['unknown contact status',fn()=>DB::table('contact_messages')->where('id',$message)->update(['status'=>'unknown']), '23514'],
            ['empty customer name',fn()=>DB::table('contact_messages')->where('id',$message)->update(['name'=>'   ']), '23514'],
            ['empty message',fn()=>DB::table('contact_messages')->where('id',$message)->update(['message'=>'   ']), '23514'],
            ['negative banner order',fn()=>DB::table('banners')->where('id',$banner)->update(['sort_order'=>-1]), '23514'],
            ['banner category requires target',fn()=>DB::table('banners')->where('id',$banner)->update(['position'=>'category','category_id'=>null]), '23514'],
            ['missing product brand',fn()=>DB::table('products')->where('id',$product)->update(['brand_id'=>-1]), '23503'],
            ['missing variant product',fn()=>DB::table('product_variants')->where('id',$variant)->update(['product_id'=>$missingUuid]), '23503'],
            ['missing batch variant',fn()=>DB::table('inventory_batches')->where('id',$batch)->update(['variant_id'=>$missingUuid]), '23503'],
            ['missing movement batch',fn()=>DB::table('inventory_movements')->where('id',$movement)->update(['batch_id'=>$missingUuid]), '23503'],
            ['missing contact assignee',fn()=>DB::table('contact_messages')->where('id',$message)->update(['assigned_to'=>-1]), '23503'],
            ['delete used brand',fn()=>DB::table('brands')->where('id',$brand)->delete(), '23503'],
            ['delete used category',fn()=>DB::table('categories')->where('id',$category)->delete(), '23503'],
            ['delete variant with inventory',fn()=>DB::table('product_variants')->where('id',$variant)->delete(), '23503'],
            ['delete product with consultations',fn()=>DB::table('products')->where('id',$product)->delete(), '23503'],
        ];
        foreach ($cases as [$label,$operation,$state]) { rejectsWrite($label,$operation,$state); }

        DB::table('users')->where('id',$user)->delete();
        $contact = DB::table('contact_messages')->where('id',$message)->first();
        ensure($contact && $contact->user_id === null && $contact->assigned_to === null, 'User deletion lost consultation');
        ensure(DB::table('posts')->where('id',$post)->exists() && DB::table('posts')->where('id',$post)->value('author_id') === null, 'User deletion lost post');
        ensure(DB::table('audit_logs')->where('id',$audit)->exists() && DB::table('audit_logs')->where('id',$audit)->value('user_id') === null, 'User deletion lost audit');
        ensure(DB::table('inventory_movements')->where('id',$movement)->exists() && DB::table('inventory_movements')->where('id',$movement)->value('created_by') === null, 'User deletion lost ledger');
        $parent = DB::table('categories')->insertGetId(['name'=>'Parent','slug'=>'integrity-parent']);
        $child = DB::table('categories')->insertGetId(['name'=>'Child','slug'=>'integrity-child','parent_id'=>$parent]);
        DB::table('categories')->where('id',$parent)->delete();
        ensure(DB::table('categories')->where('id',$child)->exists() && DB::table('categories')->where('id',$child)->value('parent_id') === null, 'Parent deletion lost child category');
        $freeProduct = DB::table('products')->insertGetId(['name'=>'Unused','slug'=>'integrity-unused']);
        $freeVariant = DB::table('product_variants')->insertGetId(['product_id'=>$freeProduct,'sku'=>'UNUSED-SKU','name'=>'Test','price'=>0]);
        $freeImage = DB::table('product_images')->insertGetId(['product_id'=>$freeProduct,'variant_id'=>$freeVariant,'storage_path'=>'products/unused.png']);
        DB::table('products')->where('id',$freeProduct)->delete();
        ensure(!DB::table('product_variants')->where('id',$freeVariant)->exists() && !DB::table('product_images')->where('id',$freeImage)->exists(), 'Product cascade failed');
        echo "PASS: $rejected additional invalid SQL writes rejected; delete RESTRICT, CASCADE and SET NULL preserve history\n";
    } finally { DB::rollBack(); }

    DB::beginTransaction();
    try {
        $rawProduct = DB::table('products')->insertGetId(['name'=>'Raw SQL test','slug'=>'raw-sql-test']);
        ensure(!DB::table('product_variants')->where('product_id',$rawProduct)->exists(), 'Raw product no-SKU probe failed');
        $rawVariant = DB::table('product_variants')->insertGetId(['product_id'=>$rawProduct,'sku'=>'RAW-SKU','name'=>'Raw','price'=>0]);
        $rawBatch = DB::table('inventory_batches')->insertGetId(['variant_id'=>$rawVariant,'batch_code'=>'RAW','quantity'=>10,'expiry_date'=>'2028-01-01']);
        ensure((int)DB::table('inventory_movements')->where('batch_id',$rawBatch)->sum('change_qty')===0, 'Raw ledger probe failed');
        $rawMovement = DB::table('inventory_movements')->insertGetId(['batch_id'=>$rawBatch,'change_qty'=>1,'reason'=>'adjust','operation_key'=>'raw-probe']);
        DB::table('inventory_movements')->where('id',$rawMovement)->update(['note'=>'Raw SQL can change history']);
        DB::table('inventory_movements')->where('id',$rawMovement)->delete();
        $a = DB::table('categories')->insertGetId(['name'=>'A','slug'=>'raw-a']);
        $b = DB::table('categories')->insertGetId(['name'=>'B','slug'=>'raw-b','parent_id'=>$a]);
        DB::table('categories')->where('id',$a)->update(['parent_id'=>$b]);
        $customer = DB::table('users')->insertGetId(['name'=>'Raw customer','email'=>'raw@example.test','password'=>'unused','role'=>'customer']);
        DB::table('contact_messages')->insert(['name'=>'Raw','phone'=>'0900000000','message'=>'Raw',
            'status'=>'resolved','handled_at'=>null,'assigned_to'=>$customer]);
        echo "LIMIT: raw SQL can create a product without SKU, stock/ledger mismatch, edit/delete movements, category cycles, and inconsistent consultation processing; these rules currently rely on application code\n";
    } finally { DB::rollBack(); }

    $service = app(InventoryService::class);
    $product = Product::create(['name'=>'Concurrency test','slug'=>'concurrency-test']);
    $variant = $product->variants()->create(['sku'=>'CONCURRENT-SKU','name'=>'Default','price'=>0]);
    $batch = $service->receive(['variant_id'=>$variant->id,'batch_code'=>'CONCURRENT-1','expiry_date'=>'2028-01-01'],5,null);
    $before = $batch->movements()->count();
    try {
        $service->move($batch,-1,'export','Fail after quantity update',-1);
        throw new RuntimeException('Missing actor FK accepted');
    } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
        ensure($exception->getStatusCode() === 403, 'Missing actor must be rejected by service authorization');
    }
    ensure($batch->refresh()->quantity === 5 && $batch->movements()->count() === $before, 'Partial inventory transaction committed');
    echo "PASS: invalid inventory actor rejected before stock or ledger changes\n";

    foreach ([[-4,1,1],[-2,2,0]] as $caseIndex=>[$delta,$commits,$rejects]) {
        $target = $caseIndex === 0 ? $batch : $service->receive(['variant_id'=>$variant->id,'batch_code'=>'CONCURRENT-2','expiry_date'=>'2028-01-01'],5,null);
        $processes = []; $names = [];
        DB::beginTransaction();
        try {
            InventoryBatch::query()->lockForUpdate()->findOrFail($target->id);
            for ($i=0;$i<2;$i++) {
                $name = 'integrity_' . bin2hex(random_bytes(8)); $names[] = $name;
                $process = proc_open([PHP_BINARY,__FILE__,'worker',$target->id,$name,(string)$delta],
                    [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
                ensure(is_resource($process),'Could not start inventory worker');
                fclose($pipes[0]); $processes[] = [$process,$pipes];
            }
            $deadline = microtime(true)+90;
            do {
                $waiting = DB::table('pg_stat_activity')->whereIn('application_name',$names)->where('wait_event_type','Lock')->count();
                if ($waiting === 2) { break; }
                ensure(microtime(true)<$deadline,'Workers did not reach concurrent row-lock contention');
                // Clear the statistics snapshot so each check sees current worker state.
                DB::select('SELECT pg_stat_clear_snapshot()');
                usleep(50000);
            } while (true);
            DB::commit();
            $results = [];
            foreach ($processes as [$process,$pipes]) {
                $out = trim(stream_get_contents($pipes[1])); $err = stream_get_contents($pipes[2]);
                fclose($pipes[1]); fclose($pipes[2]);
                ensure(proc_close($process)===0,"Worker failed: $err");
                $results[] = $out;
            }
            $processes = [];
            ensure(count(array_filter($results,fn($r)=>$r==='COMMITTED'))===$commits,'Wrong concurrent commits');
            ensure(count(array_filter($results,fn($r)=>$r==='REJECTED'))===$rejects,'Wrong concurrent rejections');
            ensure($target->refresh()->quantity===1 && (int)$target->movements()->sum('change_qty')===1 && $target->movements()->count()===1+$commits,'Concurrent stock/ledger mismatch');
            echo "PASS: 2 independent connections contended on same row; delta=$delta, committed=$commits, rejected=$rejects, stock=1, ledger=1\n";
        } finally {
            if (DB::transactionLevel()>0) { DB::rollBack(); }
            foreach ($processes as [$process,$pipes]) {
                if (is_resource($process)) { proc_terminate($process); }
                foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
                if (is_resource($process)) { proc_close($process); }
            }
        }
    }
    echo "PASS: database integrity suite complete (fixtures exist only in temporary DB)\n";
} catch (Throwable $exception) {
    fwrite(STDERR,get_class($exception).': '.$exception->getMessage()."\n".$exception->getTraceAsString()."\n");
    exit(1);
}
