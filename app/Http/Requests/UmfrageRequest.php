<?php

namespace App\Http\Requests;

use App\Models\Umfragen\Umfrage;
use App\Models\Umfragen\UmfrageFrage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Anlegen/Bearbeiten einer Umfrage (JSON aus dem Editor). Inhaltliche Regeln: UmfrageService.
 */
class UmfrageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'titel' => ['required', 'string', 'max:200'],
            'beschreibung' => ['nullable', 'string', 'max:5000'],
            'anonym' => ['boolean'],
            'namen_sichtbar' => ['nullable', Rule::in(array_keys(Umfrage::NAMEN_OPTIONEN))],
            'ergebnisse_sichtbar' => ['required', Rule::in(array_keys(Umfrage::ERGEBNISSE_OPTIONEN))],
            'start_at' => ['nullable', 'date'],
            'ende_at' => ['nullable', 'date'],
            'version' => ['nullable', 'integer'],
            'fragen' => ['required', 'array', 'min:1', 'max:50'],
            'fragen.*.id' => ['nullable', 'integer'],
            'fragen.*.typ' => ['required', Rule::in(array_keys(UmfrageFrage::TYPEN))],
            'fragen.*.text' => ['required', 'string', 'max:1000'],
            'fragen.*.hinweis' => ['nullable', 'string', 'max:500'],
            'fragen.*.pflicht' => ['boolean'],
            'fragen.*.sonstiges' => ['boolean'],
            'fragen.*.skala_min' => ['nullable', 'string', 'max:60'],
            'fragen.*.skala_max' => ['nullable', 'string', 'max:60'],
            'fragen.*.optionen' => ['nullable', 'array', 'max:30'],
            'fragen.*.optionen.*.id' => ['nullable', 'integer'],
            'fragen.*.optionen.*.text' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return [
            'titel' => 'Titel',
            'fragen' => 'Fragen',
            'fragen.*.text' => 'Fragetext',
            'ende_at' => 'Ende',
            'start_at' => 'Start',
        ];
    }

    public function messages(): array
    {
        return [
            'fragen.required' => 'Bitte mindestens eine Frage anlegen.',
            'fragen.min' => 'Bitte mindestens eine Frage anlegen.',
            'fragen.*.text.required' => 'Jede Frage braucht einen Text.',
        ];
    }
}
