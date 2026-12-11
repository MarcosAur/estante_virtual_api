<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class SeriesUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'director' => ['nullable', 'string', 'max:255'],
            'genre' => ['nullable', 'string', 'max:255'],
            'synopsis' => ['nullable', 'string'],
            'poster_path' => ['nullable', 'string'],
            'poster' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:5120'],
            'status' => ['sometimes', 'required', Rule::in(['want_to_watch', 'watching', 'watched'])],
            'started_at' => ['nullable', 'date'],
            'finished_at' => ['nullable', 'date'],
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => [
                'string',
                Rule::exists('tags', 'id')->where(function ($query) {
                    $query->where('user_id', Auth::id());
                }),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'poster.max' => 'O pôster não pode ultrapassar o tamanho máximo de 5 MB.',
            'poster.image' => 'O arquivo de pôster deve ser uma imagem válida.',
            'poster.mimes' => 'O pôster deve estar nos formatos PNG, JPG ou JPEG.',
        ];
    }
}
