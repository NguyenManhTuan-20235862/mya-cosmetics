<?php
namespace App\Observers;

use Illuminate\Database\Eloquent\Model;
use App\Services\PublicContentCache;

class PublicContentObserver
{
    public function saved(Model $model): void {$this->invalidate($model);}
    public function deleted(Model $model): void {$this->invalidate($model);}
    private function invalidate(Model $model): void
    {
        if($model instanceof \App\Models\ShopSetting)\Illuminate\Support\Facades\DB::afterCommit(fn()=>app(\App\Services\SettingsService::class)->forget());
        app(PublicContentCache::class)->invalidate($model instanceof \App\Models\Post ? 'posts' : 'catalog');
    }
}
