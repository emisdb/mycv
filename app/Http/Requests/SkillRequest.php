<?php

namespace App\Http\Requests;

use App\Services\SkillService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SkillRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(SkillService $skills): array
    {
        $current = $this->route('skill');

        return [
            'name' => [
                'required', 'string', 'max:64', 'not_in:' . SkillService::SORT,
                Rule::unique('ideas', 'name')
                    ->whereIn('topic_id', $skills->categories()->keys()->all())
                    ->ignore($current ? $current->id : null),
            ],
            'topic_id' => ['required', 'integer', Rule::in($skills->categories()->keys()->all())],
            'description' => ['required', 'string', 'max:256'],
            'text' => ['nullable', 'string', 'max:65535'],
            'icon' => ['nullable', 'string', 'max:256'],
            'badge' => ['nullable', 'string', 'max:64'],
            'badge_order' => ['nullable', 'required_with:badge', 'integer', 'min:0', 'max:99'],
            'projects' => ['array'],
            'projects.*' => ['integer', 'exists:projects,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'topic_id' => 'category',
            'text' => 'long text',
            'badge_order' => 'badge order',
        ];
    }
}
