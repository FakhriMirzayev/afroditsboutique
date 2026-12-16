<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user('admin')?->can('manage_products');
    }

    public function rules(): array
    {
        return [
            'category_id' => ['required', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'price' => ['required', 'numeric', 'min:0', 'max:999999'],
            'old_price' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'featured' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'badge' => ['nullable', 'string', 'max:30'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ];
    }

    public function attributes(): array
    {
        return [
            'category_id' => 'Kateqoriya',
            'name' => 'Məhsul adı',
            'description' => 'Təsvir',
            'price' => 'Qiymət',
            'old_price' => 'Köhnə qiymət',
            'stock' => 'Stok',
            'badge' => 'Etiket',
            'image' => 'Şəkil',
        ];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute mütləqdir.',
            'exists' => ':attribute siyahıdan seçilməlidir.',
            'numeric' => ':attribute rəqəm olmalıdır.',
            'integer' => ':attribute tam ədəd olmalıdır.',
            'min' => ':attribute mənfi ola bilməz.',
            'max' => ':attribute çox böyükdür.',
            'string' => ':attribute mətn olmalıdır.',
            'image' => 'Şəkil faylı seçin.',
            'mimes' => 'Şəkil JPG, PNG və ya WEBP olmalıdır.',
            'image.max' => 'Şəkil 10 MB-dan böyük ola bilməz.',
            'old_price.gt' => 'Köhnə qiymət indiki qiymətdən böyük olmalıdır (endirim üçün).',
        ];
    }
}
