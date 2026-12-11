<?php

namespace App\Http\Requests;

use App\Models\Season;
use App\Models\Series;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SeasonUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $series = $this->route('series');
        $season = $this->route('season');
        $seriesId = $series instanceof Series ? $series->id : null;
        $seasonId = $season instanceof Season ? $season->id : null;

        return [
            'season_number' => [
                'sometimes',
                'required',
                'integer',
                'min:1',
                Rule::unique('seasons', 'season_number')
                    ->ignore($seasonId)
                    ->where(fn ($query) => $query->where('series_id', $seriesId)->whereNull('deleted_at')),
            ],
            'title' => ['nullable', 'string', 'max:255'],
            'episodes_count' => ['sometimes', 'required', 'integer', 'min:1'],
            'release_year' => ['nullable', 'integer', 'min:1900', 'max:' . (date('Y') + 5)],
        ];
    }

    public function messages(): array
    {
        return [
            'season_number.unique' => 'Já existe uma temporada com este número nesta série.',
            'episodes_count.min' => 'A temporada deve ter pelo menos 1 episódio.',
        ];
    }
}
