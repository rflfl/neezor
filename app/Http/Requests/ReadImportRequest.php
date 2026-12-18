<?php

namespace App\Http\Requests;

class ReadImportRequest extends PrepareImportRequest
{
    public function rules(): array
    {
        return ['page' => ['sometimes', 'integer', 'min:1']];
    }
}
