<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class PrepareImportRequest extends ImportTemplateRequest
{
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json(['message' => 'invalid_envelope', 'code' => 'invalid_envelope', 'errors' => $validator->errors()], 422));
    }

    public function rules(): array
    {
        return ['entity_type' => ['required', 'in:customers,services'], 'file' => ['required', 'file']];
    }
}
