<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AuditService
{
    public function record(?User $actor, string $action, Model $entity, array $changes = []): void
    {
        // Callers supply operational metadata only, never a request or model dump.
        $allowed = array_flip(['role', 'is_active', 'fields', 'scope', 'reason_code', 'status', 'assigned_to',
            'parent_id', 'brand_id', 'category_id', 'product_id', 'variant_id', 'batch_code', 'quantity',
            'change_qty', 'reason', 'price', 'compare_price', 'cost_price', 'import_price', 'weight_gram',
            'sort_order', 'is_featured', 'is_published', 'published_at', 'handled_at', 'slug', 'sku', 'title',
            'subtotal', 'shipping_fee', 'discount_amount', 'total', 'settings', 'import_counts', 'is_approved']);
        (new AuditLog())->forceFill([
            'user_id' => $actor?->id,
            'action' => $action,
            'entity' => $entity->getTable(),
            'entity_id' => (string) $entity->getKey(),
            'changes' => array_intersect_key($changes, $allowed),
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
        ])->save();
    }
}
