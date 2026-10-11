<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class UserOauthAccount extends Model
{
    use HasUuids;
    protected $fillable = ['user_id', 'provider', 'provider_id'];
    protected function casts(): array
    {
        return [];
    }
    protected $hidden = ['provider_id'];
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}

