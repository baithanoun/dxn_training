<?php

namespace App\Http\Requests;

use App\Models\Setting;
use App\Models\Tenant;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $requiresMemberId = (bool) Setting::get('requires_member_id', true);

        return [
            'fullName' => ['required', 'string', 'max:255'],
            'email' => ['required_without:phone', 'nullable', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required_without:email', 'nullable', 'string', 'max:32', 'unique:users,phone'],
            'password' => ['required', 'string', 'min:8'],
            // Required: without it a sign-up would silently land in the default tenant.
            'joinCode' => [
                'required',
                'string',
                'max:32',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && trim($value) !== '' && Tenant::findActiveByCode($value) === null) {
                        $fail('كود الجهة غير صحيح');
                    }
                },
            ],
            'dxnId' => [$requiresMemberId ? 'required' : 'nullable', 'nullable', 'string', 'max:64'],
            'gender' => ['required', 'string', 'in:male,female'],
            'leaderDxnId' => ['nullable', 'string', 'max:64'],
            'acceptTerms' => ['required', 'accepted'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('dxnId'))) {
            $this->merge(['dxnId' => trim($this->input('dxnId'))]);
        }
        if (is_string($this->input('gender'))) {
            $this->merge(['gender' => strtolower($this->input('gender'))]);
        }
        if (is_string($this->input('leaderDxnId'))) {
            $this->merge(['leaderDxnId' => trim($this->input('leaderDxnId'))]);
        }
        if (is_string($this->input('joinCode'))) {
            $this->merge(['joinCode' => strtolower(trim($this->input('joinCode')))]);
        }
    }

    public function messages(): array
    {
        return [
            'fullName.required' => 'الاسم مطلوب',
            'email.required_without' => 'البريد الإلكتروني أو الهاتف مطلوب',
            'phone.required_without' => 'البريد الإلكتروني أو الهاتف مطلوب',
            'password.required' => 'كلمة المرور مطلوبة',
            'dxnId.required' => 'رقم العضوية مطلوب',
            'gender.required' => 'اختر الجنس',
            'gender.in' => 'اختر الجنس',
        ];
    }
}
