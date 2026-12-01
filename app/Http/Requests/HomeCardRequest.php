<?php

namespace App\Http\Requests;

use App\Services\HomeFeedService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class HomeCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(HomeFeedService $home): array
    {
        $original = $this->route('card');
        $current = $original ? $home->card($original) : null;
        $colors = array_keys(HomeFeedService::COLORS);
        if ($current) {
            $colors[] = $current['color'];
        }

        return [
            'name' => [
                'required', 'string', 'max:64', 'regex:/^[a-z0-9][a-z0-9._-]*$/i',
                Rule::notIn(array_diff($home->names(), [$original])),
            ],
            'color' => ['required', Rule::in(array_unique($colors))],
            'text' => ['required', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:255'],
            'columns' => ['required', 'array', 'size:2'],
            'columns.*.heading' => ['nullable', 'string', 'max:255'],
            'columns.*.items' => ['nullable', 'string', 'max:20000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $home = app(HomeFeedService::class);
            if (in_array(strtolower($this->input('name')[0]), ['a', 'i'], true)) {
                $validator->errors()->add('name', 'The name must not start with “a” or “i”: the parser reads <a…> as a link and <i…> as a list.');
            }
            foreach ($home->labelErrors($this->input('text')) as $error) {
                $validator->errors()->add('text', $error);
            }
            [$first, $second] = $this->columns();
            if ($first === null) {
                $validator->errors()->add('columns', $second === null
                    ? 'The popup needs at least one column (a heading or items).'
                    : 'Fill column 1 first — a single column is always column 1.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'name.regex' => 'The name may contain letters, digits, dots, dashes and underscores, starting with a letter or digit.',
            'name.not_in' => 'Another card already uses this name.',
        ];
    }

    /** The card in the shape stored in home.json. */
    public function card(): array
    {
        return [
            'name' => $this->input('name'),
            'color' => $this->input('color'),
            'text' => $this->input('text'),
            'dialog' => [
                'title' => $this->input('title'),
                'content' => array_values(array_filter($this->columns())),
            ],
        ];
    }

    /** @return array{0: ?array, 1: ?array} [heading, ...items] per column, null when empty */
    private function columns(): array
    {
        return array_map(function ($column) {
            $heading = (string)($column['heading'] ?? '');
            $lines = explode("\n", str_replace("\r", '', (string)($column['items'] ?? '')));
            $items = array_values(array_filter($lines, function ($line) {
                return trim($line) !== '';
            }));

            return $heading === '' && !$items ? null : array_merge([$heading], $items);
        }, array_values(array_pad((array)$this->input('columns', []), 2, [])));
    }
}
