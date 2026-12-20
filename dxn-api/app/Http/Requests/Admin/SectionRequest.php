<?php

namespace App\Http\Requests\Admin;

use App\Models\Section;
use App\Support\CurrentTenant;
use Illuminate\Validation\Rule;

class SectionRequest extends AdminRequest
{
    public function rules(): array
    {
        return [
            'title' => [$this->req(), 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'bagId' => ['nullable', 'integer', 'between:1,99'],
            'certificateTitle' => ['nullable', 'string', 'max:255'],
            'requiredSectionId' => ['nullable', Rule::exists('sections', 'id')->whereNull('deleted_at')->where('tenant_id', app(CurrentTenant::class)->id()), Rule::notIn([(string) $this->route('section')])],
            'status' => ['sometimes', Rule::in(Section::STATUSES)],
        ];
    }
}
