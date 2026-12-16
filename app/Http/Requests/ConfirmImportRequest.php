<?php

namespace App\Http\Requests;

class ConfirmImportRequest extends PrepareImportRequest
{
    public function rules(): array
    {
        return ['revision' => ['required', 'integer', 'min:1']];
    }
}
