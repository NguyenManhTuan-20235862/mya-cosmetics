<?php
namespace App\Http\Requests;
class SubmitStorefrontReviewRequest extends StorefrontCustomerRequest
{
    public const MAX_IMAGES = 3;
    public const MAX_IMAGE_KB = 5120;

    public function rules(): array
    {
        return [
            'product_id' => 'required|uuid',
            'rating' => 'required|integer|min:1|max:5',
            'content' => 'nullable|string|max:2000',
            'images' => 'nullable|array|max:'.self::MAX_IMAGES,
            'images.*' => 'file|mimes:jpg,jpeg,png,webp|max:'.self::MAX_IMAGE_KB,
        ];
    }

    public function attributes(): array
    {
        return ['images' => 'ảnh đánh giá', 'images.*' => 'ảnh đánh giá'];
    }

    public function messages(): array
    {
        return [
            'images.max' => 'Chỉ đính kèm tối đa '.self::MAX_IMAGES.' ảnh.',
            'images.*.mimes' => 'Chỉ nhận ảnh JPG, PNG hoặc WebP.',
            'images.*.max' => 'Mỗi ảnh tối đa 5 MB.',
            'images.*.uploaded' => 'Không tải được ảnh lên. Hãy thử lại với ảnh nhỏ hơn.',
        ];
    }
}
