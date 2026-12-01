<?php

namespace App\Http\Requests;

use App\Models\Feeds\Projects;
use App\Services\ProjectService;
use App\Services\SkillService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(ProjectService $projects, SkillService $skills): array
    {
        $current = $this->route('project');
        $categories = $skills->categories()->keys()->all();
        $features = $projects->features()->flatten()->pluck('id')->all();

        return [
            'name' => ['required', 'string', 'max:32', Rule::unique('projects', 'name')->ignore($current ? $current->id : null)],
            'start' => ['required', 'date_format:Y-m'],
            'finish' => ['required', 'date_format:Y-m', 'after_or_equal:start'],
            'employment_id' => ['required', 'integer', Rule::in($projects->employmentTypes()->pluck('id')->all())],
            'tech_id' => ['required', 'integer', Rule::in($projects->techTypes()->pluck('id')->all())],
            'skills' => ['required', 'array'],
            'skills.*' => ['integer', Rule::exists('ideas', 'id')->where(fn($query) => $query
                ->whereIn('topic_id', $categories)->where('name', '<>', SkillService::SORT))],

            'title' => ['required', 'string', 'max:256'],
            'headline' => ['nullable', 'string', 'max:256'],
            'position' => ['nullable', 'string', 'max:256'],
            'link' => ['nullable', 'url', 'max:256'],

            'client_id' => ['nullable', Rule::in(array_merge(['new'], $projects->clients()->pluck('id')->map(fn($id) => (string)$id)->all()))],
            'client_name' => ['required_if:client_id,new', 'nullable', 'string', 'max:128'],
            'client_location' => ['required_if:client_id,new', 'nullable', 'string', 'max:256'],
            'client_link' => ['nullable', 'url', 'max:256'],
            'client_industry' => ['nullable', 'string', 'max:256'],

            'tasks_heading' => ['nullable', 'string', 'max:256'],
            'tasks' => ['array'],
            'tasks.*' => ['integer', Rule::in($features)],
            'new_tasks' => ['nullable', 'string'],
            'job_heading' => ['nullable', 'string', 'max:128'],
            'job' => ['nullable', 'string'],
            'slides_folder' => ['required_with:slides', 'nullable', 'string', 'max:128'],
            'slides' => ['nullable', 'string'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $skills = (array)$this->input('skills', []);
            // Feeds\Projects breaks (usort on null) when none of the project's skills has a badge.
            if ($skills && !$validator->errors()->has('skills*') && !DB::table('idea_to_idea')
                    ->join('ideas', 'ideas.id', '=', 'idea_to_idea.cidea_id')
                    ->whereIn('idea_to_idea.pidea_id', $skills)
                    ->where('ideas.topic_id', Projects::SHORTS)->exists()) {
                $validator->errors()->add('skills', 'Select at least one skill that has a badge.');
            }
            foreach (['job' => true, 'slides' => true, 'new_tasks' => false] as $field => $nameRequired) {
                foreach (ProjectService::parseLines($this->input($field)) as $i => [$name, $description]) {
                    $line = $i + 1;
                    if ($nameRequired && blank($name)) {
                        $validator->errors()->add($field, "Line {$line} of {$this->attributes()[$field]} needs \"name: description\".");
                    } elseif (mb_strlen((string)$name) > 64 || $description === '' || mb_strlen($description) > 256) {
                        $validator->errors()->add($field, "Line {$line} of {$this->attributes()[$field]}: name up to 64 and description 1–256 characters.");
                    }
                }
            }
        });
    }

    public function attributes(): array
    {
        return [
            'employment_id' => 'employment type',
            'tech_id' => 'technology type',
            'title' => 'card title',
            'client_id' => 'client',
            'client_name' => 'client name',
            'client_location' => 'client location',
            'client_link' => 'client link',
            'client_industry' => 'client industry',
            'tasks.*' => 'task',
            'new_tasks' => 'new tasks',
            'job' => 'job lines',
            'slides' => 'slides',
            'slides_folder' => 'slides folder',
        ];
    }
}
