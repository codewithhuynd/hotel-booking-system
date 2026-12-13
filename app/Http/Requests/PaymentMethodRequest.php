<?php

namespace App\Http\Requests;

use App\Models\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Kiểm tra form thêm / sửa phương thức thanh toán (tài khoản ngân hàng, MoMo, tiền mặt...).
 */
class PaymentMethodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Quyền host đã được middleware "host" kiểm tra ở routes.
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // Chỉ nhận các loại khai báo trong PaymentMethod::TYPES.
            'type' => ['required', Rule::in(array_keys(PaymentMethod::TYPES))],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'account_name' => ['nullable', 'string', 'max:255'],
            'account_number' => ['nullable', 'string', 'max:255'],
            'phone_number' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'qr_image' => ['nullable', 'image', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Vui lòng nhập tên phương thức thanh toán.',
            'name.max' => 'Tên không được vượt quá 255 ký tự.',
            'type.required' => 'Vui lòng chọn loại thanh toán.',
            'type.in' => 'Loại thanh toán không được hỗ trợ.',
            'qr_image.image' => 'Mã QR phải là file ảnh.',
            'qr_image.max' => 'Ảnh mã QR không được vượt quá 2MB.',
        ];
    }
}
