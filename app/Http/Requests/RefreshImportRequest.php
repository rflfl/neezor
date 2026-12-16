<?php

namespace App\Http\Requests;

class RefreshImportRequest extends PrepareImportRequest
{
    public function rules(): array
    {
        return ['file' => ['prohibited']];
    }
}
