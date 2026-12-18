<?php

namespace App\Http\Controllers\Api;

use App\Domain\Imports\ConfirmImportAction;
use App\Domain\Imports\ImportFileException;
use App\Domain\Imports\ImportOperationException;
use App\Domain\Imports\ImportTemplate;
use App\Domain\Imports\PrepareImportAction;
use App\Domain\Imports\ReadImportAction;
use App\Domain\Imports\RefreshImportAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmImportRequest;
use App\Http\Requests\ImportTemplateRequest;
use App\Http\Requests\PrepareImportRequest;
use App\Http\Requests\ReadImportRequest;
use App\Http\Requests\RefreshImportRequest;
use App\Http\Resources\ImportConfirmationResource;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ImportController extends Controller
{
    public function show(ReadImportRequest $request, string $id, ReadImportAction $action)
    {
        try {
            return response()->json($action->execute($id, $request->user()->id));
        } catch (ImportOperationException $exception) {
            return response()->json(['message' => $exception->errorCode, 'code' => $exception->errorCode], $exception->getStatusCode());
        }
    }

    public function rows(ReadImportRequest $request, string $id, ReadImportAction $action)
    {
        try {
            return response()->json($action->execute($id, $request->user()->id, rows: true, page: (int) $request->validated('page', 1)));
        } catch (ImportOperationException $exception) {
            return response()->json(['message' => $exception->errorCode, 'code' => $exception->errorCode], $exception->getStatusCode());
        }
    }

    public function refresh(RefreshImportRequest $request, string $id, RefreshImportAction $action)
    {
        try {
            return response()->json($action->execute($id, $request->user()->id)->preview());
        } catch (ImportOperationException $exception) {
            return response()->json(['message' => $exception->errorCode, 'code' => $exception->errorCode], $exception->getStatusCode());
        }
    }

    public function confirm(ConfirmImportRequest $request, string $id, ConfirmImportAction $action)
    {
        try {
            return new ImportConfirmationResource($action->execute($id, (int) $request->validated('revision'), $request->user()->id));
        } catch (HttpException $exception) {
            if (in_array($exception->getStatusCode(), [409, 422, 429, 503], true)) {
                $code = $exception instanceof ImportOperationException ? $exception->errorCode : 'import_rate_limit';

                return response()->json(['message' => $code, 'code' => $code], $exception->getStatusCode(), $exception->getHeaders());
            }
            throw $exception;
        }
    }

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
