<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class ImportConfirmationResource extends JsonResource
{
    public static $wrap = null;

    public function toArray($request): array
    {
        return $this->resource;
    }
}
