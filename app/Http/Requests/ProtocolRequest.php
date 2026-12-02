<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProtocolRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return auth()->check();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'protocol'  => 'required|string',
            'completed' => 'sometimes|integer|max:1',
            'files'     => 'sometimes|array|max:20',
            'files.*'   => 'file|max:'.(int) config('app.maxFileSize', 15000),
            'dateien_entfernen'   => 'sometimes|array',
            'dateien_entfernen.*' => 'integer',
        ];
    }

    public function attributes()
    {
        return [
            'protocol' => 'Protokoll',
            'files'    => 'Dateien',
            'files.*'  => 'Datei',
        ];
    }
}
