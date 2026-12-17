<?php

namespace App\Http\Controllers;

use App\Exports\AttendanceSheetGenerator;
use App\Imports\ParticipantsImport;
use App\Models\Reservation;
use App\Models\ReservationImport;
use App\Models\ReservationParticipant;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReservationParticipantController extends Controller
{
    public function import(Request $request, $id)
    {
        try {
            $reservation = Reservation::findOrFail($id);

            if ((int) $reservation->status !== Reservation::STATUS_SERVED) {
                return response()->json([
                    'message' => 'La reservación debe estar marcada como realizada para subir la lista de asistencia.',
                ], 422);
            }

            $request->validate([
                'file' => 'required|mimes:xlsx,xls,csv|max:10240',
            ]);

            $uploadedFile = $request->file('file');
            $path = $uploadedFile->store('reservation-imports', 'public');

            $result = DB::transaction(function () use ($reservation, $uploadedFile, $path) {
                // Reemplazar registros anteriores al actualizar la lista de asistencia
                ReservationParticipant::where('reservation_id', $reservation->id)->delete();

                $import = ReservationImport::create([
                    'reservation_id' => $reservation->id,
                    'file_name' => $uploadedFile->getClientOriginalName(),
                    'file_path' => $path,
                    'user_id' => auth()->id(),
                    'status' => 1,
                ]);

                $importer = new ParticipantsImport($reservation->id, $import->id);
                Excel::import($importer, $uploadedFile);

                if (!$importer->hasFoundValidHeader()) {
                    throw new Exception(
                        'El formato del archivo no es válido. Utiliza la plantilla de Registro y Control de Asistencia (columnas: Nombre del Participante, Nombre del Distribuidor, Puesto, Capacitación, Calificación).'
                    );
                }

                if ($importer->getImportedCount() === 0) {
                    throw new Exception('No se encontraron participantes con nombre registrado en el archivo.');
                }

                $import->update([
                    'total_participants' => $importer->getImportedCount(),
                    'sheet_metadata' => $importer->getMetadata(),
                ]);

                return [
                    'count' => $importer->getImportedCount(),
                    'import' => $import,
                ];
            });

            return response()->json([
                'message' => "Lista de asistencia actualizada correctamente ({$result['count']} participantes registrados).",
                'total_participants' => $result['count'],
                'import' => $result['import'],
                'participants' => $reservation->participants()->orderBy('participant_number')->get(),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function downloadTemplate(Request $request, $id = null)
    {
        try {
            $reservation = $id ? Reservation::findOrFail($id) : null;
            $spreadsheet = AttendanceSheetGenerator::build($reservation);

            $fileName = $reservation
                ? "Registro_Asistencia_Reserva_{$reservation->id}.xlsx"
                : 'Formato_Registro_Asistencia.xlsx';

            return response()->streamDownload(function () use ($spreadsheet) {
                $writer = new Xlsx($spreadsheet);
                $writer->save('php://output');
            }, $fileName, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'max-age=0',
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'No se pudo generar la plantilla: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function storeParticipant(Request $request, $id)
    {
        try {
            $reservation = Reservation::findOrFail($id);

            if ((int) $reservation->status !== Reservation::STATUS_SERVED) {
                return response()->json([
                    'message' => 'La reservación debe estar finalizada para registrar asistentes.',
                ], 422);
            }

            $validated = $request->validate([
                'full_name' => 'required|string|max:255',
                'company' => 'nullable|string|max:255',
                'position' => 'nullable|string|max:255',
                'training_topic' => 'nullable|string|max:255',
                'grade' => 'nullable|numeric|min:0|max:10',
                'email' => 'nullable|email|max:255',
                'phone' => 'nullable|string|max:50',
                'notes' => 'nullable|string|max:1000',
            ]);

            $nextNumber = ((int) $reservation->participants()->max('participant_number')) + 1;
            $grade = array_key_exists('grade', $validated) && $validated['grade'] !== null && $validated['grade'] !== ''
                ? round((float) $validated['grade'], 2)
                : null;

            $participant = ReservationParticipant::create([
                'reservation_id' => $reservation->id,
                'participant_number' => $nextNumber,
                'full_name' => trim($validated['full_name']),
                'company' => $validated['company'] ?? null,
                'position' => $validated['position'] ?? null,
                'training_topic' => $validated['training_topic'] ?? null,
                'grade' => $grade,
                'approval_status' => $grade !== null ? ($grade >= 8.0 ? 'Aprobado' : 'No aprobado') : null,
                'evaluation_status' => $grade !== null ? 2 : 0,
                'attendance' => true,
                'email' => $validated['email'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ]);

            return response()->json([
                'message' => 'Participante agregado correctamente.',
                'participant' => $participant,
            ], 201);
        } catch (Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function updateParticipant(Request $request, $participantId)
    {
        try {
            $participant = ReservationParticipant::findOrFail($participantId);

            $validated = $request->validate([
                'full_name' => 'required|string|max:255',
                'company' => 'nullable|string|max:255',
                'position' => 'nullable|string|max:255',
                'training_topic' => 'nullable|string|max:255',
                'grade' => 'nullable|numeric|min:0|max:10',
                'attendance' => 'nullable|boolean',
                'notes' => 'nullable|string|max:1000',
            ]);

            $grade = array_key_exists('grade', $validated) && $validated['grade'] !== null && $validated['grade'] !== ''
                ? round((float) $validated['grade'], 2)
                : null;

            $participant->update([
                'full_name' => trim($validated['full_name']),
                'company' => $validated['company'] ?? null,
                'position' => $validated['position'] ?? null,
                'training_topic' => $validated['training_topic'] ?? null,
                'grade' => $grade,
                'approval_status' => $grade !== null ? ($grade >= 8.0 ? 'Aprobado' : 'No aprobado') : null,
                'evaluation_status' => $grade !== null ? 2 : 0,
                'attendance' => $validated['attendance'] ?? $participant->attendance,
                'notes' => $validated['notes'] ?? $participant->notes,
            ]);

            return response()->json([
                'message' => 'Participante actualizado correctamente.',
                'participant' => $participant->fresh(),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function destroyParticipant($participantId)
    {
        try {
            $participant = ReservationParticipant::findOrFail($participantId);
            $participant->delete();

            return response()->json([
                'message' => 'Participante eliminado de la lista.',
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
