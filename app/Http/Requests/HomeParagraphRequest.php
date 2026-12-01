<?php

namespace App\Http\Requests;

use App\Services\HomeFeedService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class HomeParagraphRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('text'))) {
            $this->merge(['text' => str_replace("\r", '', $this->input('text'))]);
        }
    }

    public function rules(): array
    {
        return [
            'text' => ['required', 'string', 'max:10000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $home = app(HomeFeedService::class);
            foreach ($home->paragraphErrors($this->input('text'), $home->names()) as $error) {
                $validator->errors()->add('text', $error);
            }
        });
    }
}
