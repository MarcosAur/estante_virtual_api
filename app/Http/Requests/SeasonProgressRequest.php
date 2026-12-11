<?php

namespace App\Http\Requests;

use App\Models\Season;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SeasonProgressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $season = $this->route('season');
        $currentEpisodeRules = ['required', 'integer', 'min:0'];

        if ($season instanceof Season && $season->episodes_count > 0) {
            $currentEpisodeRules[] = 'max:' . $season->episodes_count;
        }

        return [
            'current_episode' => $currentEpisodeRules,
            'status' => ['nullable', Rule::in(['want_to_watch', 'watching', 'watched'])],
            'finished_at' => ['nullable', 'date'],
            'logged_at' => ['nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'current_episode.max' => 'O episódio atual não pode ser superior ao total de episódios da temporada (:max).',
            'current_episode.min' => 'O episódio atual não pode ser negativo.',
        ];
    }
}
