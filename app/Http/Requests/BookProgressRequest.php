<?php

namespace App\Http\Requests;

use App\Models\Book;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BookProgressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $book = $this->route('book');
        $currentPageRules = ['required', 'integer', 'min:0'];

        if ($book instanceof Book && $book->pages > 0) {
            $currentPageRules[] = 'max:' . $book->pages;
        }

        return [
            'current_page' => $currentPageRules,
            'status' => ['nullable', Rule::in(['want_to_read', 'reading', 'read'])],
            'finished_at' => ['nullable', 'date'],
            'logged_at' => ['nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'current_page.max' => 'A página atual não pode ser superior ao total de páginas do livro (:max).',
            'current_page.min' => 'A página atual não pode ser negativa.',
        ];
    }
}
