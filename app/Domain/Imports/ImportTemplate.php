<?php

namespace App\Domain\Imports;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ImportTemplate
{
    public const HEADERS = [
        'customers' => ['name', 'phone', 'email', 'birth_date', 'notes'],
        'services' => ['name', 'duration', 'price', 'professional_percentage', 'salon_percentage'],
    ];

    public const INSTRUCTIONS = [
        'customers' => 'Obrigatórios: name (até 255 caracteres), phone (10 ou 11 dígitos brasileiros, prefixo 55 permitido). Opcionais: email válido, birth_date YYYY-MM-DD ou DD/MM/YYYY (data real), notes. Dados tratados como texto.',
        'services' => 'Obrigatórios: name (até 255 caracteres), duration (inteiro 5–480 minutos), price (não negativo, 1234.56 ou 1234,56, sem milhar), professional_percentage e salon_percentage (0–100, soma 100). Dados tratados como texto.',
    ];

    public function download(string $entity, string $format): StreamedResponse
    {
        $headers = self::HEADERS[$entity];

        return response()->streamDownload(function () use ($headers, $entity, $format) {
            if ($format === 'csv') {
                $stream = fopen('php://output', 'wb');
                fwrite($stream, "\xEF\xBB\xBF");
                fputcsv($stream, $headers, ',', '"', '');
                fclose($stream);

                return;
            }
            $writer = new Writer;
            $writer->openToFile('php://output');
            try {
                $writer->addRow(Row::fromValues($headers));
                $writer->getCurrentSheet()->setName($entity);
                $writer->addNewSheetAndMakeItCurrent()->setName('Instruções');
                $writer->addRow(Row::fromValues([self::INSTRUCTIONS[$entity]]));
            } finally {
                $writer->close();
            }
        }, 'neezor-'.$entity.'.'.$format, [
            'Content-Type' => $format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Import-Instructions' => rawurlencode(self::INSTRUCTIONS[$entity]),
        ]);
    }
}
