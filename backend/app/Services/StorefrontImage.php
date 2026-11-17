<?php
namespace App\Services;

use App\Support\PrivateReviewStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StorefrontImage
{
    public function store(UploadedFile $file,string $directory):string
    {
        if(!in_array($directory,['products','banners','posts','brands','categories'],true))throw new \LogicException('Invalid image directory.');
        $bytes=method_exists($file,'get') ? $file->get() : file_get_contents($file->getRealPath());
        $result=$this->optimize($bytes);
        $path=$directory.'/'.Str::uuid().'.'.$result['extension'];
        Storage::disk('s3')->put($path,$result['bytes'],['visibility'=>'private','ContentType'=>$result['mime'],'CacheControl'=>$directory==='brands' ? 'private,no-store' : 'public,max-age=31536000,immutable']);
        return $path;
    }

    /** Review photos stay in the private review bucket; they are served through the approved-review endpoint only. */
    public function storeReview(UploadedFile $file):string
    {
        $result=$this->optimize($file->get());
        if(!in_array($result['extension'],['jpg','png','webp'],true))throw ValidationException::withMessages(['images'=>'Chỉ nhận ảnh JPG, PNG hoặc WebP.']);
        $path='reviews/'.Str::uuid().'.'.$result['extension'];
        PrivateReviewStorage::disk()->put($path,$result['bytes'],['visibility'=>'private','ContentType'=>$result['mime']]);
        return $path;
    }

    /** @param list<string> $paths Only paths this request created. */
    public function deleteReview(array $paths):void
    {
        foreach($paths as $path){try{PrivateReviewStorage::disk()->delete($path);}catch(\Throwable $error){report($error);}}
    }

    public function optimize(string $bytes):array
    {
        $info=@getimagesizefromstring($bytes);
        if(!$info || strlen($bytes)>5*1024*1024 || $info[0]*$info[1]>16000000)throw ValidationException::withMessages(['image'=>'Ảnh không hợp lệ hoặc quá lớn. Giới hạn 5 MB và 16 triệu pixel.']);
        $extensions=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif','image/avif'=>'avif'];
        $mime=$info['mime'];if(!isset($extensions[$mime]))throw ValidationException::withMessages(['image'=>'Định dạng ảnh không được hỗ trợ.']);
        // Decode and re-encode every accepted format; never publish original uploaded bytes.
        // GIF becomes a static PNG. Unsupported GD codecs are rejected rather than passed through.
        if($mime==='image/gif')$mime='image/png';
        if(($mime==='image/avif' && !function_exists('imageavif')) || ($mime==='image/webp' && !function_exists('imagewebp')))throw ValidationException::withMessages(['image'=>'Máy chủ chưa hỗ trợ giải mã định dạng này.']);
        $image=@imagecreatefromstring($bytes);if(!$image)throw ValidationException::withMessages(['image'=>'Không thể đọc ảnh.']);
        $orientation=$mime==='image/jpeg' ? $this->orientation($bytes):1;
        try{
            if(in_array($orientation,[2,4,5,7],true))imageflip($image,in_array($orientation,[4,5],true) ? IMG_FLIP_VERTICAL:IMG_FLIP_HORIZONTAL);
            $angle=match($orientation){3=>180,5,6,7=>-90,8=>90,default=>0};
            if($angle){$rotated=imagerotate($image,$angle,0);if(!$rotated)throw new \RuntimeException('Image rotation failed.');imagedestroy($image);$image=$rotated;}
            $width=imagesx($image);$height=imagesy($image);$scale=min(1,2000/max($width,$height));
            if($scale<1){$target=imagecreatetruecolor((int)round($width*$scale),(int)round($height*$scale));imagealphablending($target,false);imagesavealpha($target,true);imagecopyresampled($target,$image,0,0,0,0,imagesx($target),imagesy($target),$width,$height);imagedestroy($image);$image=$target;}
            ob_start();try{imagesavealpha($image,true);$ok=match($mime){'image/png'=>imagepng($image,null,7),'image/webp'=>imagewebp($image,null,82),'image/avif'=>imageavif($image,null,65),default=>imagejpeg($image,null,82)};$encoded=ob_get_contents();}finally{ob_end_clean();}
            if(!$ok || !$encoded)throw new \RuntimeException('Image encoding failed.');
            return ['bytes'=>$encoded,'extension'=>$extensions[$mime],'mime'=>$mime];
        }finally{imagedestroy($image);}
    }

    private function orientation(string $jpeg):int
    {
        // Read the small EXIF orientation field without requiring another PHP extension.
        $offset=2;$length=strlen($jpeg);
        while($offset+4<$length && ord($jpeg[$offset])===255){$marker=ord($jpeg[$offset+1]);if(in_array($marker,[218,217],true))break;$size=unpack('n',substr($jpeg,$offset+2,2))[1];if($size<2 || $offset+2+$size>$length)break;
            $segment=substr($jpeg,$offset+4,$size-2);$offset+=2+$size;
            if($marker!==225 || !str_starts_with($segment,"Exif\0\0"))continue;
            $tiff=substr($segment,6);$little=str_starts_with($tiff,'II');if(strlen($tiff)<8 || (!$little && !str_starts_with($tiff,'MM')))return 1;
            $word=fn($s)=>unpack($little?'v':'n',$s)[1];$long=fn($s)=>unpack($little?'V':'N',$s)[1];$ifd=$long(substr($tiff,4,4));if($ifd+2>strlen($tiff))return 1;
            $count=$word(substr($tiff,$ifd,2));for($i=0;$i<$count;$i++){$at=$ifd+2+12*$i;if($at+12>strlen($tiff))break;if($word(substr($tiff,$at,2))===274 && $word(substr($tiff,$at+2,2))===3 && $long(substr($tiff,$at+4,4))===1){$value=$word(substr($tiff,$at+8,2));return $value>=1 && $value<=8 ? $value:1;}}
        }return 1;
    }
}
