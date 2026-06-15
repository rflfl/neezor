<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DateRange
{
    public static function parseOrFail(Request $request): array|JsonResponse
    {
        if (($request->start_date && !$request->end_date) || (!$request->start_date && $request->end_date)) {
            return response()->json([
                'message' => 'Os parâmetros "start_date" e "end_date" devem ser informados juntos.',
                'errors' => [
                    'start_date' => 'Informe start_date e end_date juntos, ou nenhum dos dois.',
                ],
            ], 422);
        }

        if (!$request->start_date && !$request->end_date) {
            return [Carbon::today()->startOfMonth(), Carbon::today()->endOfMonth()];
        }

        $errors = [];

        if (! self::isValidDate($request->start_date)) {
            $errors['start_date'] = 'Parâmetro "start_date" inválido. Use o formato YYYY-MM-DD.';
        }

        if (! self::isValidDate($request->end_date)) {
            $errors['end_date'] = 'Parâmetro "end_date" inválido. Use o formato YYYY-MM-DD.';
        }

        if (empty($errors) && $request->end_date < $request->start_date) {
            $errors['end_date'] = 'A data final deve ser maior ou igual à data inicial.';
        }

        if ($errors) {
            return response()->json([
                'message' => reset($errors),
                'errors' => $errors,
            ], 422);
        }

        return [
            Carbon::parse($request->start_date)->startOfDay(),
            Carbon::parse($request->end_date)->endOfDay(),
        ];
    }

    private static function isValidDate(string $date): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return false;
        }
        [$year, $month, $day] = explode('-', $date);

        return checkdate((int) $month, (int) $day, (int) $year);
    }
}
