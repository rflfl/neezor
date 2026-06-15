<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class DateRange
{
    public static function parseOrFail(Request $request): array
    {
        if (($request->start_date && !$request->end_date) || (!$request->start_date && $request->end_date)) {
            throw ValidationException::withMessages([
                'start_date' => ['Informe start_date e end_date juntos, ou nenhum dos dois.'],
            ]);
        }

        if (!$request->start_date && !$request->end_date) {
            $now = Carbon::today();

            return [$now->startOfMonth(), $now->copy()->endOfMonth()];
        }

        if (! is_string($request->start_date) || ! is_string($request->end_date)) {
            throw ValidationException::withMessages([
                'start_date' => ['Parâmetros inválidos.'],
            ]);
        }

        $errors = [];

        if (! self::isValidDate($request->start_date)) {
            $errors['start_date'] = ['Parâmetro "start_date" inválido. Use o formato YYYY-MM-DD.'];
        }

        if (! self::isValidDate($request->end_date)) {
            $errors['end_date'] = ['Parâmetro "end_date" inválido. Use o formato YYYY-MM-DD.'];
        }

        if (empty($errors) && $request->end_date < $request->start_date) {
            $errors['end_date'] = ['A data final deve ser maior ou igual à data inicial.'];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [
            Carbon::parse($request->start_date)->startOfDay(),
            Carbon::parse($request->end_date)->endOfDay(),
        ];
    }

    public static function isValidDate(string $date): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return false;
        }
        [$year, $month, $day] = explode('-', $date);

        return checkdate((int) $month, (int) $day, (int) $year);
    }

    public static function parseSingleOrFail(string $field, mixed $raw): Carbon
    {
        if (! is_string($raw) || ! self::isValidDate($raw)) {
            throw ValidationException::withMessages([
                $field => ['Parâmetro "' . $field . '" inválido. Use o formato YYYY-MM-DD.'],
            ]);
        }

        return Carbon::parse($raw);
    }
}
