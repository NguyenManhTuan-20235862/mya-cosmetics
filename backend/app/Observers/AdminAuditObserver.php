<?php
namespace App\Observers;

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
        $actor = auth()->user();
        if (!$actor?->isBackoffice()) { return; }
        unset($changes['password'], $changes['remember_token']);
        $changes['fields'] = array_keys($changes);
        app(\App\Services\AuditService::class)->record($actor, $action, $model, $changes);
    }
}

