<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Mein Profil → KI-Assistent (MCP): Token erstellen (Hinweis muss bestätigt werden). */
class StoreMcpTokenRequest extends FormRequest
{
    protected $errorBag = 'mcpToken';

    public function authorize(): bool
    {
        return $this->user()?->can('use mcp') ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'laufzeit' => ['required', 'integer', Rule::in(array_keys((array) config('mcp_server.laufzeiten')))],
            'hinweis' => ['accepted'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'Bezeichnung',
            'laufzeit' => 'Laufzeit',
            'hinweis' => 'Datenschutz-Hinweis',
        ];
    }

    public function messages(): array
    {
        return [
            'hinweis.accepted' => 'Bitte bestätigen Sie den Datenschutz-Hinweis.',
        ];
    }
}
