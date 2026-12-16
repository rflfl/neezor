<?php

namespace App\Http\Controllers\Api;

use App\Domain\Imports\ImportFileException;
use App\Domain\Imports\ImportTemplate;
use App\Domain\Imports\PrepareImportAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\ImportTemplateRequest;
use App\Http\Requests\PrepareImportRequest;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ImportController extends Controller
{
    public function store(PrepareImportRequest $request, PrepareImportAction $action)
    {
        try {
            return response()->json($action->execute($request->user()->id, $request->validated('entity_type'), $request->file('file'))->preview(), 201);
        } catch (ImportFileException $exception) {
            return response()->json(['message' => $exception->errorCode, 'code' => $exception->errorCode], 422);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() === 503) {
                return response()->json(['message' => 'import_unavailable', 'code' => 'import_unavailable'], 503);
            }
            if ($exception->getStatusCode() === 429) {
                return response()->json(['message' => 'import_rate_limit', 'code' => 'import_rate_limit'], 429, $exception->getHeaders());
            }
            throw $exception;
        }
    }

    public function template(ImportTemplateRequest $request, string $entity, string $format, ImportTemplate $template): StreamedResponse
    {
        return $template->download($entity, $format);
    }
}
