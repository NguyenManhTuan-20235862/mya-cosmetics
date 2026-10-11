<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AuditLog extends Model
{
    protected $fillable = [];
    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }
    public const UPDATED_AT = null;
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    protected static function booted(): void
    {
        static::saving(function (self $log) { if ($log->exists) { throw new \LogicException('Nhật ký không được sửa.'); } });
        static::deleting(fn () => throw new \LogicException('Nhật ký không được xóa.'));
    }
}

