<?php

namespace App\Http\Controllers\Api;

use App\Domain\Imports\ImportTemplate;
use App\Http\Controllers\Controller;
use App\Http\Requests\ImportTemplateRequest;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportController extends Controller
{
    public function template(ImportTemplateRequest $request, string $entity, string $format, ImportTemplate $template): StreamedResponse
    {
        return $template->download($entity, $format);
    }
}
