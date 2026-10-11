<?php
namespace App\Observers;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

class AdminAuditObserver
{
    public function created(Model $model): void { $this->record($model, 'created', $model->getAttributes()); }
    public function deleted(Model $model): void { $this->record($model, 'deleted', ['product_id' => $model->getAttribute('product_id')]); }
    public function updated(Model $model): void
    {
        $changes = $model->getChanges();
        unset($changes['updated_at']);
        if ($changes !== []) { $this->record($model, 'updated', $changes); }
    }

    private function record(Model $model, string $action, array $changes): void
    {
        // Only admin operations are recorded; never store contact contents or personal data.
        if (!auth()->user()?->isAdmin()) { return; }
        $allowed = array_flip(['name', 'title', 'slug', 'sku', 'parent_id', 'brand_id', 'category_id', 'product_id', 'variant_id',
            'batch_code', 'quantity', 'change_qty', 'reason', 'price', 'compare_price', 'cost_price', 'import_price',
            'weight_gram', 'sort_order', 'is_active', 'is_featured', 'is_published', 'published_at', 'status', 'assigned_to', 'handled_at']);
        if ($model instanceof \App\Models\ContactMessage) { unset($allowed['name']); }
        $log = new AuditLog();
        $log->forceFill([
            'user_id' => auth()->id(), 'action' => $action, 'entity' => $model->getTable(),
            'entity_id' => (string) $model->getKey(), 'changes' => array_intersect_key($changes, $allowed),
            'ip_address' => request()->ip(),
        ])->save();
    }
}

