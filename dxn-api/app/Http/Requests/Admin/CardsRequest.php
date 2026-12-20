<?php

namespace App\Http\Requests\Admin;

class CardsRequest extends AdminRequest
{
    public function rules(): array
    {
        return [
            'cards' => ['present', 'array'],
            'cards.*.title' => ['required', 'string', 'max:255'],
            'cards.*.body' => ['required', 'string', 'max:5000'],
            'cards.*.tip' => ['nullable', 'string', 'max:5000'],
            'cards.*.mediaUrl' => ['nullable', 'string', 'max:255'],
            'cards.*.media' => ['nullable', 'array'],
            'cards.*.media.*.type' => ['sometimes', 'in:image,video,audio,pdf,word,youtube'],
            'cards.*.media.*.url' => ['sometimes', 'string', 'max:255'],
            'cards.*.media.*.order_index' => ['sometimes', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'cards.*.title.required' => 'عنوان البطاقة رقم :position مطلوب.',
            'cards.*.body.required' => 'محتوى البطاقة رقم :position مطلوب.',
            'cards.*.title.string' => 'عنوان البطاقة يجب أن يكون نصاً.',
            'cards.*.body.string' => 'محتوى البطاقة يجب أن يكون نصاً.',
        ];
    }

    public function attributes(): array
    {
        return [
            'cards.*.title' => 'عنوان البطاقة',
            'cards.*.body' => 'محتوى البطاقة',
        ];
    }
}
