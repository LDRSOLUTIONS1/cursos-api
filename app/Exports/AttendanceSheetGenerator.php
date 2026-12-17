<?php

namespace App\Exports;

use App\Models\Reservation;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;

class AttendanceSheetGenerator
{
    public static function build(?Reservation $reservation = null, ?string $logoPath = null): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $instructorName = '';
        $courseTitle = '';
        $dateText = '';
        $locationText = '';
        $startTime = '';
        $endTime = '';
        $durationText = '';
        $targetAudience = 'Distribuidor';
        $modality = 'Presencial';
        $participants = [];

        if ($reservation) {
            $reservation->loadMissing([
                'course',
                'student',
                'schedule.instructor',
                'schedule.state',
                'schedule.municipality',
                'imports',
                'participants',
            ]);

            $schedule = $reservation->schedule;
            $course = $reservation->course ?? $schedule?->course;
            $latestImport = $reservation->imports->sortByDesc('id')->first();
            $meta = $latestImport?->sheet_metadata ?? [];

            $courseTitle = $meta['course_name'] ?? ($course?->title ?? '');

            if (!empty($meta['instructor_name'])) {
                $instructorName = $meta['instructor_name'];
            } elseif ($schedule?->instructor) {
                $inst = $schedule->instructor;
                $instructorName = trim("{$inst->name} {$inst->first_last_name} {$inst->second_last_name}");
            }

            $sheetTitle = $instructorName !== ''
                ? mb_substr(explode(' ', $instructorName)[0], 0, 28)
                : 'Asistencia';
            $sheet->setTitle($sheetTitle);

            if (!empty($meta['date_text'])) {
                $dateText = $meta['date_text'];
            } elseif ($schedule?->start_date) {
                $start = Carbon::parse($schedule->start_date);
                $end = $schedule->end_date ? Carbon::parse($schedule->end_date) : null;
                if ($end && !$start->isSameDay($end)) {
                    if ($start->format('m/Y') === $end->format('m/Y')) {
                        $dateText = $start->format('d') . ' - ' . $end->format('d/m/Y');
                    } else {
                        $dateText = $start->format('d/m/Y') . ' - ' . $end->format('d/m/Y');
                    }
                } else {
                    $dateText = $start->format('d/m/Y');
                }
            }

            if (!empty($meta['start_time'])) {
                $startTime = $meta['start_time'];
            } elseif ($schedule?->start_date) {
                $startTime = Carbon::parse($schedule->start_date)->format('H:i') . ' hrs';
            }

            if (!empty($meta['end_time'])) {
                $endTime = $meta['end_time'];
            } elseif ($schedule?->end_date) {
                $endTime = Carbon::parse($schedule->end_date)->format('H:i') . ' hrs';
            }

            if (!empty($meta['total_duration'])) {
                $durationText = $meta['total_duration'];
            } elseif ($course?->duration) {
                $durationText = (string) $course->duration;
            } elseif ($schedule?->start_date && $schedule?->end_date) {
                $s = Carbon::parse($schedule->start_date);
                $e = Carbon::parse($schedule->end_date);
                $mins = max(0, $s->diffInMinutes($e, false));
                if ($mins > 0 && $mins <= 24 * 60) {
                    $durationText = round($mins / 60, 1) . ' hrs';
                }
            }

            if (!empty($meta['location_text'])) {
                $locationText = $meta['location_text'];
            } else {
                $parts = array_filter([
                    $schedule?->location,
                    $schedule?->municipality?->name,
                    $schedule?->state?->name,
                ]);
                $locationText = implode(', ', $parts);
            }

            if (!empty($meta['target_audience'])) {
                $targetAudience = $meta['target_audience'];
            } elseif ($reservation->student) {
                $targetAudience = $reservation->student->razon_social
                    ?: trim("{$reservation->student->name} {$reservation->student->first_last_name}")
                    ?: 'Distribuidor';
            }

            $modality = $meta['modality'] ?? ucfirst((string) ($course?->modality ?? 'Presencial'));
            $participants = $reservation->participants->sortBy('participant_number')->values()->all();
        } else {
            $sheet->setTitle('Registro Asistencia');
        }

        // Anchos de columna equivalentes al documento oficial
        $widths = [
            'A' => 3,
            'B' => 7,
            'C' => 34,
            'D' => 24,
            'E' => 28,
            'F' => 22,
            'G' => 14,
            'H' => 16,
            'I' => 12,
            'J' => 12,
        ];
        foreach ($widths as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        // Logo opcional arriba a la derecha
        if ($logoPath && is_file($logoPath)) {
            try {
                $drawing = new Drawing();
                $drawing->setName('Logo');
                $drawing->setDescription('FOTON');
                $drawing->setPath($logoPath);
                $drawing->setHeight(36);
                $drawing->setCoordinates('I1');
                $drawing->setWorksheet($sheet);
            } catch (\Throwable $e) {
                // Continuar sin logo si no es accesible
            }
        }

        // Título principal B2:J3
        $sheet->mergeCells('B2:J3');
        $sheet->setCellValue('B2', 'REGISTRO Y CONTROL DE ASISTENCIA A CAPACITACIÓN');
        $sheet->getStyle('B2:J3')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 14,
                'color' => ['argb' => 'FFFFFFFF'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FF1B365D'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(20);
        $sheet->getRowDimension(3)->setRowHeight(20);

        // Metadatos del curso (Filas 4 a 7)
        $sheet->setCellValue('B4', 'Curso:');
        $sheet->mergeCells('C4:F4');
        $sheet->setCellValue('C4', $courseTitle);
        $sheet->setCellValue('G4', 'Fecha:');
        $sheet->mergeCells('H4:J4');
        $sheet->setCellValue('H4', $dateText);

        $sheet->setCellValue('B5', 'Instructor:');
        $sheet->mergeCells('C5:F5');
        $sheet->setCellValue('C5', $instructorName);
        $sheet->setCellValue('G5', 'Lugar:');
        $sheet->mergeCells('H5:J5');
        $sheet->setCellValue('H5', $locationText);

        $sheet->setCellValue('B6', 'Inicio:');
        $sheet->setCellValue('C6', $startTime);
        $sheet->setCellValue('D6', 'Fin:');
        $sheet->mergeCells('E6:F6');
        $sheet->setCellValue('E6', $endTime);
        $sheet->setCellValue('G6', 'Duracion Total');
        $sheet->mergeCells('H6:J6');
        $sheet->setCellValue('H6', $durationText);

        $sheet->setCellValue('B7', 'Curso dirigido a:');
        $sheet->mergeCells('C7:F7');
        $sheet->setCellValue('C7', $targetAudience);
        $sheet->setCellValue('G7', 'Modalidad:');
        $sheet->mergeCells('H7:J7');
        $sheet->setCellValue('H7', $modality);

        $labelStyle = [
            'font' => ['bold' => true, 'size' => 10, 'color' => ['argb' => 'FF1B365D']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE0E0E0']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ];
        foreach (['B4:B7', 'D6', 'G4:G7'] as $range) {
            $sheet->getStyle($range)->applyFromArray($labelStyle);
        }
        $sheet->getStyle('B4:J7')->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['argb' => 'FFCCCCCC'],
                ],
            ],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        for ($r = 4; $r <= 7; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(20);
        }

        // Resumen KPIs (Filas 10 y 11)
        $totalSlots = max(20, count($participants) + 5);
        $lastRow = 13 + $totalSlots;

        $sheet->mergeCells('B10:D10');
        $sheet->setCellValue('B10', 'Total Asistentes');
        $sheet->mergeCells('E10:F10');
        $sheet->setCellValue('E10', 'Aprobados');
        $sheet->mergeCells('G10:J10');
        $sheet->setCellValue('G10', 'No aprobados');

        $sheet->mergeCells('B11:D11');
        $sheet->setCellValue('B11', "=COUNTA(C14:C{$lastRow})");
        $sheet->mergeCells('E11:F11');
        $sheet->setCellValue('E11', "=COUNTIF(H14:H{$lastRow}, \"Aprobado\")");
        $sheet->mergeCells('G11:J11');
        $sheet->setCellValue('G11', "=COUNTIF(H14:H{$lastRow}, \"No aprobado\")");

        $sheet->getStyle('B10:J10')->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['argb' => 'FF1B365D']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE0E0E0']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getStyle('B11:J11')->applyFromArray([
            'font' => ['bold' => true, 'size' => 12],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getStyle('B10:J11')->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['argb' => 'FFCCCCCC'],
                ],
            ],
        ]);

        // Encabezados de tabla (Fila 13)
        $headers = [
            'B13' => 'No.',
            'C13' => 'Nombre del Participante',
            'D13' => 'Nombre del Distribuidor',
            'E13' => 'Puesto',
            'F13' => 'Capacitación',
            'G13' => 'Calificación',
            'H13' => 'Estatus',
            'I13' => 'Firma',
        ];
        foreach ($headers as $cell => $text) {
            $sheet->setCellValue($cell, $text);
        }
        $sheet->mergeCells('I13:J13');
        $sheet->getStyle('B13:J13')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 10,
                'color' => ['argb' => 'FFFFFFFF'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FF1B365D'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['argb' => 'FF1B365D'],
                ],
            ],
        ]);
        $sheet->getRowDimension(13)->setRowHeight(24);
        $sheet->freezePane('B14');

        // Filas de participantes (Fila 14 en adelante)
        for ($i = 0; $i < $totalSlots; $i++) {
            $rowNum = 14 + $i;
            $participant = $participants[$i] ?? null;

            $sheet->mergeCells("I{$rowNum}:J{$rowNum}");
            $sheet->setCellValue("B{$rowNum}", $i + 1);

            if ($participant) {
                $sheet->setCellValue("C{$rowNum}", $participant->full_name);
                $sheet->setCellValue("D{$rowNum}", $participant->company);
                $sheet->setCellValue("E{$rowNum}", $participant->position);
                $sheet->setCellValue("F{$rowNum}", $participant->training_topic);
                if ($participant->grade !== null) {
                    $sheet->setCellValue("G{$rowNum}", (float) $participant->grade);
                }
            }

            $sheet->setCellValue(
                "H{$rowNum}",
                "=IF(G{$rowNum}=\"\", \"\", IF(G{$rowNum}>=8, \"Aprobado\", \"No aprobado\"))"
            );

            $bgColor = ($i % 2 === 1) ? 'FFF8F9FA' : 'FFFFFFFF';
            $sheet->getStyle("B{$rowNum}:J{$rowNum}")->applyFromArray([
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => $bgColor],
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['argb' => 'FFD9E1EC'],
                    ],
                ],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ]);
            $sheet->getStyle("B{$rowNum}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("G{$rowNum}:H{$rowNum}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getRowDimension($rowNum)->setRowHeight(20);
        }

        return $spreadsheet;
    }
}
