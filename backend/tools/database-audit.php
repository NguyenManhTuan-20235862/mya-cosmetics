<?php
// Read-only audit of the current database. Output counts, never customer data.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$checks = [
    'unvalidated_constraints' => "SELECT COUNT(*) AS total FROM pg_constraint c JOIN pg_namespace n ON n.oid=c.connamespace WHERE n.nspname='public' AND NOT c.convalidated",
    'invalid_indexes' => "SELECT COUNT(*) AS total FROM pg_index i JOIN pg_class t ON t.oid=i.indrelid JOIN pg_namespace n ON n.oid=t.relnamespace WHERE n.nspname='public' AND (NOT i.indisvalid OR NOT i.indisready)",
    'stock_ledger_mismatches' => "SELECT COUNT(*) AS total FROM inventory_batches b LEFT JOIN (SELECT batch_id, SUM(change_qty) AS balance FROM inventory_movements GROUP BY batch_id) m ON m.batch_id=b.id WHERE b.quantity<>COALESCE(m.balance,0)",
    'products_without_sku' => "SELECT COUNT(*) AS total FROM products p WHERE NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id=p.id)",
    'wrong_image_variants' => "SELECT COUNT(*) AS total FROM product_images i LEFT JOIN product_variants v ON v.id=i.variant_id WHERE i.variant_id IS NOT NULL AND (v.id IS NULL OR v.product_id<>i.product_id)",
    'wrong_contact_variants' => "SELECT COUNT(*) AS total FROM contact_messages c LEFT JOIN product_variants v ON v.id=c.variant_id WHERE c.variant_id IS NOT NULL AND (v.id IS NULL OR c.product_id IS NULL OR v.product_id<>c.product_id)",
    'category_cycles' => "WITH RECURSIVE tree AS (SELECT id AS start_id,id,parent_id,ARRAY[id] AS path,false AS cycle FROM categories UNION ALL SELECT t.start_id,c.id,c.parent_id,t.path||c.id,c.id=ANY(t.path) FROM tree t JOIN categories c ON c.id=t.parent_id WHERE NOT t.cycle) SELECT COUNT(DISTINCT start_id) AS total FROM tree WHERE cycle",
    'invalid_assignees' => "SELECT COUNT(*) AS total FROM contact_messages c JOIN users u ON u.id=c.assigned_to WHERE c.status IN ('new','in_progress') AND (NOT u.is_active OR u.role NOT IN ('admin','staff'))",
    'inconsistent_handled_dates' => "SELECT COUNT(*) AS total FROM contact_messages WHERE (status IN ('resolved','closed') AND handled_at IS NULL) OR (status IN ('new','in_progress') AND handled_at IS NOT NULL)",
];
// Older schema remains auditable while the new commerce migrations are rolled back.
if (\Illuminate\Support\Facades\Schema::hasTable('orders')) {
    $checks += [
        'empty_or_mismatched_orders' => "SELECT COUNT(*) AS total FROM orders o LEFT JOIN (SELECT order_id,SUM(line_total) AS subtotal,COUNT(*) AS lines FROM order_items GROUP BY order_id) i ON i.order_id=o.id WHERE COALESCE(i.lines,0)=0 OR o.subtotal<>COALESCE(i.subtotal,0)",
        'coupon_usage_count_mismatches' => "SELECT COUNT(*) AS total FROM coupons c LEFT JOIN (SELECT coupon_id,COUNT(*) AS uses FROM coupon_usages GROUP BY coupon_id) u ON u.coupon_id=c.id WHERE c.used_count<>COALESCE(u.uses,0)",
        'coupon_usage_wrong_owner' => "SELECT COUNT(*) AS total FROM coupon_usages u JOIN orders o ON o.id=u.order_id WHERE u.user_id IS DISTINCT FROM o.user_id",
        'loyalty_balance_mismatches' => "SELECT COUNT(*) AS total FROM users u LEFT JOIN (SELECT user_id,SUM(points) AS points FROM loyalty_transactions GROUP BY user_id) l ON l.user_id=u.id WHERE u.loyalty_points<>COALESCE(l.points,0)",
        'order_status_history_mismatches' => "SELECT COUNT(*) AS total FROM orders o LEFT JOIN LATERAL (SELECT status FROM order_status_history WHERE order_id=o.id ORDER BY created_at DESC,id DESC LIMIT 1) h ON true WHERE h.status IS DISTINCT FROM o.status",
    ];
}

try {
    DB::beginTransaction();
    DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    DB::statement("SET LOCAL statement_timeout = '30s'");
    $issues = 0;
    foreach ($checks as $label => $sql) {
        $count = (int) DB::selectOne($sql)->total;
        $issues += $count;
        echo ($count === 0 ? 'PASS' : 'ISSUE') . ": $label=$count\n";
    }
    echo "ROWS: products=" . DB::table('products')->count() . ", variants=" . DB::table('product_variants')->count()
        . ", batches=" . DB::table('inventory_batches')->count() . ", contacts=" . DB::table('contact_messages')->count() . "\n";
    echo $issues === 0 ? "PASS: read-only audit found no current inconsistencies\n" : "ISSUE: current data needs review\n";
} catch (Throwable $exception) {
    $failure = $exception;
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
} finally {
    if (DB::transactionLevel() > 0) { DB::rollBack(); }
}
exit(isset($failure) || ($issues ?? 1) > 0 ? 1 : 0);
