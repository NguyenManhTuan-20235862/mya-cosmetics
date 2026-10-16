<?php
namespace App\Filament\Support;

use App\Models\{Banner,Category,Product};
use Illuminate\Validation\ValidationException;

class BannerDestination
{
    public static function resolve(string $kind,mixed $target,?string $custom): ?string
    {
        if($kind==='none')return null;
        if($kind==='custom'){
            if(!Banner::validLink($custom))throw ValidationException::withMessages(['link_url'=>'Nhập đường dẫn bắt đầu bằng / hoặc URL http/https hợp lệ.']);
            return $custom;
        }
        if($kind==='product' && is_string($target) && \Illuminate\Support\Str::isUuid($target)){
            $record=app(\App\Services\PublicCatalog::class)->available()->whereKey($target)->first();$prefix='/products/';
        }elseif($kind==='category' && is_scalar($target) && ctype_digit((string)$target) && strlen((string)$target)<=18){
            $record=Category::visibleOnStorefront()->whereKey($target)->first();$prefix='/categories/';
        }else $record=null;
        if(!$record)throw ValidationException::withMessages(['link_url'=>'Hãy chọn sản phẩm hoặc danh mục còn tồn tại.']);
        return $prefix.rawurlencode($record->slug);
    }
}
