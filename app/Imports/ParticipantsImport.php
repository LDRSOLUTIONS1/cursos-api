<?php

namespace App\Imports;

use App\Models\ReservationParticipant;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class ParticipantsImport implements ToCollection, WithCalculatedFormulas
{
    protected int $reservationId;
    protected int $importId;
    protected int $importedCount = 0;
    protected bool $foundValidHeader = false;
    protected array $metadata = [];

    public function __construct(int $reservationId, int $importId)
    {
        $this->reservationId = $reservationId;
        $this->importId = $importId;
    }

    public function getImportedCount(): int
    {
        return $this->importedCount;
    }

    public function hasFoundValidHeader(): bool
    {
        return $this->foundValidHeader;
    }

    public function getMetadata(): array
    {
        return $this->metadata;
    }

    protected function normalize(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $text = mb_strtolower(trim((string) $value), 'UTF-8');
        $text = strtr($text, [
            'á' => 'a',
            'é' => 'e',
            'í' => 'i',
            'ó' => 'o',
            'ú' => 'u',
            'ü' => 'u',
            'ñ' => 'n',
        ]);
        $text = preg_replace('/[:.*]+$/u', '', $text);
        $text = preg_replace('/\s+/u', ' ', $text);

        return trim($text);
    }

    protected function isFormulaError($value): bool
    {
        if ($value === null) {
            return false;
        }
        $str = trim((string) $value);
        return str_starts_with($str, '#')
            || stripos($str, 'Err:') === 0
            || $str === '*';
    }

    protected function formatMetadataValue(string $key, $raw): ?string
    {
        if ($raw === null || $this->isFormulaError($raw)) {
            return null;
        }

        if (is_numeric($raw)) {
            $num = (float) $raw;
            if (in_array($key, ['start_time', 'end_time'], true) && $num >= 0 && $num < 1) {
                try {
                    return ExcelDate::excelToDateTimeObject($num)->format('H:i') . ' hrs';
                } catch (\Throwable $e) {
                    return (string) $raw;
                }
            }
            if ($key === 'date_text' && $num > 25000 && $num < 80000) {
                try {
                    return ExcelDate::excelToDateTimeObject($num)->format('d/m/Y');
                } catch (\Throwable $e) {
                    return (string) $raw;
                }
            }
        }

        $clean = trim((string) $raw);
        return $clean !== '' ? $clean : null;
    }

    protected function extractSheetMetadata(Collection $rows, int $headerRowIndex): void
    {
        $labelMap = [
            'curso' => 'course_name',
            'fecha' => 'date_text',
            'instructor' => 'instructor_name',
            'lugar' => 'location_text',
            'inicio' => 'start_time',
            'fin' => 'end_time',
            'duracion total' => 'total_duration',
            'duracion' => 'total_duration',
            'curso dirigido a' => 'target_audience',
            'dirigido a' => 'target_audience',
            'modalidad' => 'modality',
        ];

        for ($r = 0; $r < $headerRowIndex; $r++) {
            $row = $rows[$r] ?? null;
            if (!$row) {
                continue;
            }
            $cells = is_array($row) ? array_values($row) : $row->values()->all();
            $count = count($cells);

            for ($c = 0; $c < $count; $c++) {
                $norm = $this->normalize((string) ($cells[$c] ?? ''));
                if ($norm === '' || !isset($labelMap[$norm])) {
                    continue;
                }

                $metaKey = $labelMap[$norm];
                for ($next = $c + 1; $next < min($c + 5, $count); $next++) {
                    $candidate = $cells[$next] ?? null;
                    $candidateNorm = $this->normalize((string) ($candidate ?? ''));
                    if ($candidateNorm !== '' && isset($labelMap[$candidateNorm])) {
                        break;
                    }
                    $formatted = $this->formatMetadataValue($metaKey, $candidate);
                    if ($formatted !== null) {
                        $this->metadata[$metaKey] = $formatted;
                        break;
                    }
                }
            }
        }

        if (
            empty($this->metadata['total_duration'])
            && !empty($this->metadata['start_time'])
            && !empty($this->metadata['end_time'])
        ) {
            if (
                preg_match('/(\d{1,2}):(\d{2})/', $this->metadata['start_time'], $m1)
                && preg_match('/(\d{1,2}):(\d{2})/', $this->metadata['end_time'], $m2)
            ) {
                $startMinutes = ((int) $m1[1]) * 60 + ((int) $m1[2]);
                $endMinutes = ((int) $m2[1]) * 60 + ((int) $m2[2]);
                if ($endMinutes > $startMinutes) {
                    $hours = round(($endMinutes - $startMinutes) / 60, 1);
                    $this->metadata['total_duration'] = $hours . ' hrs';
                }
            }
        }
    }

    protected function detectHeaderRow(Collection $rows): ?array
    {
        $maxScan = min(30, $rows->count());

        for ($r = 0; $r < $maxScan; $r++) {
            $row = $rows[$r];
            $cells = is_array($row) ? array_values($row) : $row->values()->all();

            $colMap = [];
            foreach ($cells as $idx => $cell) {
                $norm = $this->normalize((string) ($cell ?? ''));
                if ($norm === '') {
                    continue;
                }

                if (in_array($norm, ['no', 'num', 'numero', '#'], true) && !isset($colMap['number'])) {
                    $colMap['number'] = $idx;
                } elseif (
                    in_array($norm, ['nombre del participante', 'participante', 'nombre completo', 'nombre', 'nombres'], true)
                    && !isset($colMap['full_name'])
                ) {
                    $colMap['full_name'] = $idx;
                } elseif (
                    in_array($norm, ['nombre del distribuidor', 'distribuidor', 'empresa', 'compania', 'razon social'], true)
                    && !isset($colMap['company'])
                ) {
                    $colMap['company'] = $idx;
                } elseif (in_array($norm, ['puesto', 'cargo', 'rol'], true) && !isset($colMap['position'])) {
                    $colMap['position'] = $idx;
                } elseif (
                    in_array($norm, ['capacitacion', 'tema', 'modulo', 'segmento', 'curso especifico'], true)
                    && !isset($colMap['training_topic'])
                ) {
                    $colMap['training_topic'] = $idx;
                } elseif (
                    in_array($norm, ['calificacion', 'calif', 'nota', 'promedio', 'puntaje'], true)
                    && !isset($colMap['grade'])
                ) {
                    $colMap['grade'] = $idx;
                } elseif (in_array($norm, ['estatus', 'estado', 'resultado'], true) && !isset($colMap['status'])) {
                    $colMap['status'] = $idx;
                } elseif (in_array($norm, ['correo', 'email', 'correo electronico'], true) && !isset($colMap['email'])) {
                    $colMap['email'] = $idx;
                } elseif (in_array($norm, ['telefono', 'celular', 'tel'], true) && !isset($colMap['phone'])) {
                    $colMap['phone'] = $idx;
                } elseif (in_array($norm, ['observaciones', 'notas', 'comentarios'], true) && !isset($colMap['notes'])) {
                    $colMap['notes'] = $idx;
                }
            }

            if (
                isset($colMap['full_name'])
                && (isset($colMap['company']) || isset($colMap['position']) || isset($colMap['training_topic']) || isset($colMap['grade']))
            ) {
                return [
                    'headerRowIndex' => $r,
                    'colMap' => $colMap,
                ];
            }
        }

        return null;
    }

    public function collection(Collection $rows): void
    {
        if ($rows->isEmpty()) {
            return;
        }

        $detected = $this->detectHeaderRow($rows);
        if (!$detected) {
            return;
        }

        $this->foundValidHeader = true;
        $headerRowIndex = $detected['headerRowIndex'];
        $colMap = $detected['colMap'];

        if ($headerRowIndex > 0 && empty($this->metadata)) {
            $this->extractSheetMetadata($rows, $headerRowIndex);
        }

        $totalRows = $rows->count();
        $seq = $this->importedCount;

        for ($r = $headerRowIndex + 1; $r < $totalRows; $r++) {
            $row = $rows[$r];
            $cells = is_array($row) ? array_values($row) : $row->values()->all();

            $rawName = $cells[$colMap['full_name']] ?? null;
            if ($rawName === null || $this->isFormulaError($rawName)) {
                continue;
            }

            $fullName = trim(preg_replace('/\s+/u', ' ', (string) $rawName));
            if ($fullName === '') {
                continue;
            }

            // Evitar filas repetidas de encabezado si hubiera salto de página
            if (in_array($this->normalize($fullName), ['nombre del participante', 'nombre'], true)) {
                continue;
            }

            $seq++;
            $rawNumber = isset($colMap['number']) ? ($cells[$colMap['number']] ?? null) : null;
            $participantNumber = is_numeric($rawNumber) ? (int) $rawNumber : $seq;

            $company = isset($colMap['company']) ? trim((string) ($cells[$colMap['company']] ?? '')) : null;
            $position = isset($colMap['position']) ? trim((string) ($cells[$colMap['position']] ?? '')) : null;
            $trainingTopic = isset($colMap['training_topic']) ? trim((string) ($cells[$colMap['training_topic']] ?? '')) : null;
            $email = isset($colMap['email']) ? trim((string) ($cells[$colMap['email']] ?? '')) : null;
            $phone = isset($colMap['phone']) ? trim((string) ($cells[$colMap['phone']] ?? '')) : null;
            $notes = isset($colMap['notes']) ? trim((string) ($cells[$colMap['notes']] ?? '')) : null;

            $grade = null;
            if (isset($colMap['grade'])) {
                $rawGrade = $cells[$colMap['grade']] ?? null;
                if ($rawGrade !== null && !$this->isFormulaError($rawGrade)) {
                    $normalizedGrade = str_replace(',', '.', trim((string) $rawGrade));
                    if ($normalizedGrade !== '' && is_numeric($normalizedGrade)) {
                        $grade = round((float) $normalizedGrade, 2);
                    }
                }
            }

            $approvalStatus = null;
            if ($grade !== null) {
                $approvalStatus = $grade >= 8.0 ? 'Aprobado' : 'No aprobado';
            } elseif (isset($colMap['status'])) {
                $rawStatus = $cells[$colMap['status']] ?? null;
                if ($rawStatus !== null && !$this->isFormulaError($rawStatus)) {
                    $normStatus = $this->normalize((string) $rawStatus);
                    if (str_contains($normStatus, 'no aprobado') || str_contains($normStatus, 'reprobado')) {
                        $approvalStatus = 'No aprobado';
                    } elseif (str_contains($normStatus, 'aprobado')) {
                        $approvalStatus = 'Aprobado';
                    }
                }
            }

            ReservationParticipant::create([
                'reservation_id' => $this->reservationId,
                'reservation_import_id' => $this->importId,
                'participant_number' => $participantNumber,
                'full_name' => $fullName,
                'email' => $email !== '' ? $email : null,
                'phone' => $phone !== '' ? $phone : null,
                'company' => $company !== '' ? $company : null,
                'position' => $position !== '' ? $position : null,
                'training_topic' => $trainingTopic !== '' ? $trainingTopic : null,
                'evaluation_status' => $grade !== null ? 2 : 0,
                'attendance' => true,
                'grade' => $grade,
                'approval_status' => $approvalStatus,
                'notes' => $notes !== '' ? $notes : null,
            ]);

            $this->importedCount++;
        }
    }
}
