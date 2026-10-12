<?php
namespace App\Models;
class ShopSetting extends \Illuminate\Database\Eloquent\Model
{
    protected $primaryKey = 'key'; public $incrementing = false; protected $keyType = 'string';
    protected $fillable = []; protected function casts(): array { return ['value' => 'integer']; }
}
