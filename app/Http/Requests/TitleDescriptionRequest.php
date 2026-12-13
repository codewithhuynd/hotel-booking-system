<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Form chỉ gồm "tiêu đề + mô tả".
 * Dùng chung cho Dịch vụ (Service) và Mục giới thiệu (AboutSection) vì hai form giống hệt nhau.
 */
class TitleDescriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Quyền host đã được middleware "host" kiểm tra ở routes.
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Vui lòng nhập tiêu đề.',
            'title.max' => 'Tiêu đề không được vượt quá 255 ký tự.',
            'description.required' => 'Vui lòng nhập mô tả.',
        ];
    }
}
