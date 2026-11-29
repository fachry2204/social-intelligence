<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IntelligenceFilter extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'project' => 'nullable|integer|min:1', 'platform' => 'nullable|in:instagram,facebook,threads,tiktok,x',
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'q' => 'nullable|string|max:200', 'sentiment' => 'nullable|in:POSITIVE,NEGATIVE,NEUTRAL,MIXED,UNCERTAIN',
            'type' => 'nullable|in:post,comment', 'topic' => 'nullable|string|max:40', 'emotion' => 'nullable|string|max:30',
            'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1|max:100',
        ];
    }
}
