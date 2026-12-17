<?php

namespace App\Http\Controllers;

use App\Mail\HorarioActualizado;
use App\Mail\Instructor;
use App\Mail\NuevoHorario;
use App\Models\EventsSchedule;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Mail;
use Carbon\Carbon;

class EventsScheduleController extends Controller
{
    public function index($user_id)
    {
        try {
            $schedule = EventsSchedule::with([
                'course',
                'instructor',
                'reservations' => fn ($q) => $q->withCount('participants'),
                'reservations.student',
                'state',
                'municipality',
                'admins'
            ])
                ->whereHas('admins', function ($q) use ($user_id) {
                    $q->where('users.id', $user_id);
                })
                ->get();

            return response()->json($schedule, 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Error al obtener los cursos',
                'mensaje' => $e->getMessage()
            ], 500);
        }
    }

    public function Allindex(Request $request)
    {
        try {
            $query = EventsSchedule::with([
                'course',
                'course.models',
                'course.segment',
                'instructor',
                'reservations' => fn ($q) => $q->withCount('participants'),
                'reservations.student',
                'state',
                'municipality',
                'admins'
            ])
                ->where('event_type', 'curso');

            if ($request->has('nombre') && !empty($request->nombre)) {
                $search = $request->nombre;
                $query->whereHas('course', function ($q) use ($search) {
                    $q->where('title', 'LIKE', "%{$search}%");
                });
            }

            if ($request->has('category_id') && !empty($request->category_id)) {
                $category_id = $request->category_id;
                $query->whereHas('course', function ($q) use ($category_id) {
                    $q->where('category_id', $category_id);
                });
            }

            if ($request->has('model_id') && !empty($request->model_id)) {
                $model_id = $request->model_id;
                $query->whereHas('course', function ($q) use ($model_id) {
                    $q->where('model_id', $model_id);
                });
            }

            $schedule = $query->get();

            return response()->json($schedule, 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Error al obtener los cursos',
                'mensaje' => $e->getMessage()
            ], 500);
        }
    }

    public function indexCount($user_id)
    {
        try {
            $schedule = EventsSchedule::select('id')
                ->where('event_type', 'curso')
                ->whereHas('admins', function ($q) use ($user_id) {
                    $q->where('users.id', $user_id);
                })
                ->get();

            return response()->json($schedule, 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Error al obtener los cursos',
                'mensaje' => $e->getMessage()
            ], 500);
        }
    }

    public function indexTypeUserAgenda($id)
    {
        try {

            $user = User::findOrFail($id);

            $query = EventsSchedule::with([
                'course',
                'instructor',
                'reservations' => fn ($q) => $q->withCount('participants'),
                'reservations.student',
                'state',
                'municipality'
            ]);

            if (
                $user->type_user == User::Admin ||
                $user->type_user == User::SubAdmin
            ) {

                $schedule = $query->get();
            } else {

                $schedule = $query
                    ->whereHas('course', function ($query) use ($id) {
                        $query->where('instructor_id', $id);
                    })
                    ->orWhereHas('reservations', function ($query) use ($id) {
                        $query->where('student_id', $id);
                    })
                    ->get();
            }

            return response()->json($schedule, 200);
        } catch (\Exception $e) {

            return response()->json([
                'error' => 'Error al obtener los cursos',
                'mensaje' => $e->getMessage()
            ], 500);
        }
    }

    public function indexTypeUserAgendaCount($id)
    {
        try {

            $user = User::findOrFail($id);

            $query = EventsSchedule::query();

            if (
                $user->type_user == User::Admin ||
                $user->type_user == User::SubAdmin
            ) {

                $schedule = $query
                    ->select('id')
                    ->get();
            } else {

                $schedule = $query
                    ->whereHas('course', function ($query) use ($id) {
                        $query->where('instructor_id', $id);
                    })
                    ->orWhereHas('reservations', function ($query) use ($id) {
                        $query->where('student_id', $id);
                    })
                    ->select('id')
                    ->get();
            }

            return response()->json($schedule, 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Error al obtener los cursos',
                'mensaje' => $e->getMessage()
            ], 500);
        }
    }

    public function getDates()
    {
        $dates = EventsSchedule::with([
            'instructor',
            'course',
            'reservations.student',
            'state',
            'municipality'
        ])
            ->select(
                'id',
                'instructor_id',
                'course_id',
                'event_type',
                'reference_id',
                'start_date',
                'end_date',
                'state_id',
                'municipality_id'
            )
            ->orderBy('start_date', 'asc')
            ->get()
            ->map(function ($schedule) {
                $firstReservation = $schedule->reservations->first();

                return [
                    'id' => $schedule->id,
                    'event_type' => $schedule->event_type,
                    'reference_id' => $schedule->reference_id,
                    'start_date' => $schedule->start_date,
                    'end_date' => $schedule->end_date,

                    'instructor_id' => $schedule->instructor_id,
                    'instructor_name' => $schedule->instructor?->name,
                    'instructor_first_last_name' => $schedule->instructor?->first_last_name,
                    'instructor_second_last_name' => $schedule->instructor?->second_last_name,
                    'collaborator_number' => $schedule->instructor?->collaborator_number,

                    'course_title' => $schedule->course?->title,

                    'client_id' => $firstReservation?->student_id,
                    'client_name' => $firstReservation?->student?->name,
                    'client_first_last_name' => $firstReservation?->student?->first_last_name,
                    'client_second_last_name' => $firstReservation?->student?->second_last_name,
                    'client_razon_social' => $firstReservation?->student?->razon_social,
                    'client_phone' => $firstReservation?->student?->phone,
                    'course_status' => $firstReservation?->status,

                    'state_name' => $schedule->state?->name,
                    'municipality_name' => $schedule->municipality?->name,
                ];
            });

        return response()->json($dates);
    }

    public function getDatesAdmin($user_id)
    {
        $dates = EventsSchedule::with([
            'instructor',
            'course',
            'reservations.student',
            'state',
            'municipality'
        ])
            ->select(
                'id',
                'instructor_id',
                'course_id',
                'event_type',
                'reference_id',
                'start_date',
                'end_date',
                'state_id',
                'municipality_id'
            )
            ->orderBy('start_date', 'asc')
            ->whereHas('admins', function ($q) use ($user_id) {
                $q->where('users.id', $user_id);
            })
            ->get()
            ->map(function ($schedule) {
                $firstReservation = $schedule->reservations->first();

                return [
                    'id' => $schedule->id,
                    'event_type' => $schedule->event_type,
                    'reference_id' => $schedule->reference_id,
                    'start_date' => $schedule->start_date,
                    'end_date' => $schedule->end_date,

                    'instructor_id' => $schedule->instructor_id,
                    'instructor_name' => $schedule->instructor?->name,
                    'instructor_first_last_name' => $schedule->instructor?->first_last_name,
                    'instructor_second_last_name' => $schedule->instructor?->second_last_name,
                    'collaborator_number' => $schedule->instructor?->collaborator_number,

                    'course_title' => $schedule->course?->title,

                    'client_id' => $firstReservation?->student_id,
                    'client_name' => $firstReservation?->student?->name,
                    'client_first_last_name' => $firstReservation?->student?->first_last_name,
                    'client_second_last_name' => $firstReservation?->student?->second_last_name,
                    'client_razon_social' => $firstReservation?->student?->razon_social,
                    'client_phone' => $firstReservation?->student?->phone,
                    'course_status' => $firstReservation?->status,

                    'state_name' => $schedule->state?->name,
                    'municipality_name' => $schedule->municipality?->name,
                ];
            });

        return response()->json($dates);
    }

    public function getDatesTypeUser($id)
    {
        $dates = EventsSchedule::with([
            'instructor',
            'course',
            'reservations.student',
            'state',
            'municipality'
        ])
            ->select(
                'id',
                'instructor_id',
                'course_id',
                'event_type',
                'reference_id',
                'start_date',
                'end_date',
                'state_id',
                'municipality_id'
            )
            ->orderBy('start_date', 'asc')
            ->where(function ($query) use ($id) {
                $query->where('instructor_id', $id)
                    ->orWhereHas('course', function ($subQuery) use ($id) {
                        $subQuery->where('instructor_id', $id);
                    })
                    ->orWhereHas('reservations', function ($subQuery) use ($id) {
                        $subQuery->where('student_id', $id);
                    });
            })
            ->get()
            ->map(function ($schedule) {
                $firstReservation = $schedule->reservations->first();

                return [
                    'id' => $schedule->id,
                    'event_type' => $schedule->event_type,
                    'reference_id' => $schedule->reference_id,
                    'start_date' => $schedule->start_date,
                    'end_date' => $schedule->end_date,

                    'instructor_id' => $schedule->instructor_id,
                    'instructor_name' => $schedule->instructor?->name,
                    'instructor_first_last_name' => $schedule->instructor?->first_last_name,
                    'instructor_second_last_name' => $schedule->instructor?->second_last_name,
                    'collaborator_number' => $schedule->instructor?->collaborator_number,

                    'course_title' => $schedule->course?->title,

                    'client_id' => $firstReservation?->student_id,
                    'client_name' => $firstReservation?->student?->name,
                    'client_first_last_name' => $firstReservation?->student?->first_last_name,
                    'client_second_last_name' => $firstReservation?->student?->second_last_name,
                    'client_razon_social' => $firstReservation?->student?->razon_social,
                    'client_phone' => $firstReservation?->student?->phone,
                    'course_status' => $firstReservation?->status,

                    'state_name' => $schedule->state?->name,
                    'municipality_name' => $schedule->municipality?->name,
                ];
            });

        return response()->json($dates);
    }

    public function show($id)
    {
        try {
            $schedule = EventsSchedule::with([
                'state',
                'municipality',
                'course',
                'course.category',
                'course.models',
                'course.segment',
                'course.user',
                'instructor',
                'reservations',
                'reservations.student',
                'reservations.imports',
                'reservations.participants' => fn ($q) => $q->orderBy('participant_number')->orderBy('id'),
            ])->findOrFail($id);

            return response()->json($schedule, 200);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Categoría no encontrada', 'mensaje' => $e->getMessage()], 404);
        }
    }

    public function store(Request $request)
    {
        try {
            $validated = $request->validate([
                'course_id'       => 'required|exists:courses,id',
                'user_ids'        => 'required|array|min:1',
                'user_ids.*'      => 'exists:users,id',
                'state_id'        => 'required|exists:states,id',
                'municipality_id' => 'required|exists:municipalities,id',
                'start_date'      => 'required|date_format:Y-m-d H:i:s',
                'location'        => 'required|string|max:255',
            ], [
                'course_id.required'       => 'El ID del curso es obligatorio.',
                'course_id.exists'         => 'El curso seleccionado no existe.',
                'user_ids.required'        => 'Los IDs de los admins son obligatorios.',
                'user_ids.array'           => 'Los IDs de los admins deben ser un arreglo.',
                'user_ids.min'             => 'Debe proporcionar al menos un ID de admin.',
                'user_ids.*.exists'        => 'Uno o más IDs de admins no existen.',
                'state_id.required'        => 'El estado es obligatorio.',
                'state_id.exists'          => 'El estado seleccionado no existe.',
                'municipality_id.required' => 'El municipio es obligatorio.',
                'municipality_id.exists'   => 'El municipio seleccionado no existe.',
                'start_date.required'      => 'La fecha de inicio es obligatoria.',
                'start_date.date_format'   => 'La fecha de inicio debe tener el formato AAAA-MM-DD HH:MM:SS.',
                'location.required'        => 'La ubicación es obligatoria.',
                'location.string'          => 'La ubicación debe ser una cadena de texto.',
                'location.max'             => 'La ubicación no debe exceder los 255 caracteres.',
            ]);

            $date = Carbon::parse($validated['start_date']);
            $now  = Carbon::now();

            $existingSchedulesCount = EventsSchedule::where('course_id', $validated['course_id'])
                ->whereDate('start_date', $date->toDateString())
                ->count();

            if ($existingSchedulesCount >= 6) {
                return response()->json([
                    'success' => false,
                    'error'   => 'Solo se pueden registrar hasta 6 horarios para este curso en la misma fecha.',
                ], 422);
            }

            if ($date->lt($now)) {
                return response()->json([
                    'success' => false,
                    'error' => 'No puedes agendar en una fecha u hora pasada.'
                ], 422);
            }

            if ($date->lt($now->copy()->addHour())) {
                return response()->json([
                    'success' => false,
                    'error' => 'No puedes agendar dentro de la próxima hora.'
                ], 422);
            }

            $schedule = EventsSchedule::create([
                'course_id'       => $validated['course_id'],
                'event_type'      => 'curso',
                'reference_id'    => $validated['course_id'],
                'state_id'        => $validated['state_id'],
                'municipality_id' => $validated['municipality_id'],
                'start_date'      => $validated['start_date'],
                'location'        => $validated['location'],
            ]);

            $schedule->admins()->attach($validated['user_ids']);

            $reservation = Reservation::create([
                'student_id'  => Auth::id(),
                'course_id'   => $validated['course_id'],
                'schedule_id' => $schedule->id,
                'status'      => Reservation::STATUS_PENDING,
            ]);

            $url = getBaseUrl();
            $courseOwner = $schedule->course->user;
            if ($courseOwner && $courseOwner->email) {
                Mail::to($courseOwner->email)->send(new NuevoHorario($schedule, $reservation, $url));
            }

            return response()->json([
                'success'     => true,
                'mensaje'     => 'Horario y reserva creados correctamente.',
                'schedule'    => $schedule->load('admins'),
                'reservation' => $reservation->load(['student', 'course', 'schedule']),
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'success'  => false,
                'error'    => 'Error de validación.',
                'errors'   => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error'   => 'Error al crear el horario y reserva.',
                'mensaje' => $e->getMessage(),
            ], 500);
        }
    }

    public function storeByAdmin(Request $request)
    {
        try {
            $validated = $request->validate([
                'course_id'       => 'required|exists:courses,id',
                'student_id'      => 'nullable|exists:users,id',
                'distribuidor_id' => 'nullable',
                'state_id'        => 'required|exists:states,id',
                'municipality_id' => 'required|exists:municipalities,id',
                'start_date'      => 'required|date_format:Y-m-d H:i:s',
                'end_date'        => 'required|date_format:Y-m-d H:i:s',
                'location'        => 'required|string|max:255',
                'name'            => 'nullable|string|max:255',
                'razon_social'    => 'nullable|string|max:255',
            ], [
                'course_id.required'       => 'El ID del curso es obligatorio.',
                'course_id.exists'         => 'El curso seleccionado no existe.',
                'student_id.exists'        => 'El cliente seleccionado no existe.',
                'state_id.required'        => 'El estado es obligatorio.',
                'state_id.exists'          => 'El estado seleccionado no existe.',
                'municipality_id.required' => 'El municipio es obligatorio.',
                'municipality_id.exists'   => 'El municipio seleccionado no existe.',
                'start_date.required'      => 'La fecha de inicio es obligatoria.',
                'start_date.date_format'   => 'La fecha de inicio debe tener el formato AAAA-MM-DD HH:MM:SS.',
                'end_date.required'        => 'La fecha de fin es obligatoria.',
                'end_date.date_format'     => 'La fecha de fin debe tener el formato AAAA-MM-DD HH:MM:SS.',
                'location.required'        => 'La ubicación es obligatoria.',
                'location.string'          => 'La ubicación debe ser una cadena de texto.',
                'location.max'             => 'La ubicación no debe exceder los 255 caracteres.',
                'name.string'             => 'El nombre debe ser una cadena de texto.',
                'name.max'                => 'El nombre no debe exceder los 255 caracteres.',
                'razon_social.string'     => 'La razón social debe ser una cadena de texto.',
                'razon_social.max'        => 'La razón social no debe exceder los 255 caracteres.',
            ]);

            $date = Carbon::parse($validated['start_date']);
            $now  = Carbon::now();

            $existingSchedulesCount  = EventsSchedule::where('course_id', $validated['course_id'])
                ->whereDate('start_date', $date->toDateString())
                ->count();

            if ($existingSchedulesCount >= 6) {
                return response()->json([
                    'success' => false,
                    'error'   => 'Solo se pueden registrar hasta 6 horarios para este curso en la misma fecha.',
                ], 422);
            }

            // if ($date->lt($now)) {
            //     return response()->json([
            //         'success' => false,
            //         'error' => 'No puedes agendar en una fecha u hora pasada.'
            //     ], 422);
            // }

            // $oneHourLater = $now->copy()->addHour();
            // if ($date->lt($oneHourLater)) {
            //     return response()->json([
            //         'success' => false,
            //         'error' => 'No puedes agendar dentro de la próxima hora.'
            //     ], 422);
            // }

            $schedule = EventsSchedule::create(array_merge(
                $validated,
                [
                    'course_id'       => $validated['course_id'],
                    'event_type'      => 'curso',
                    'reference_id'    => $validated['course_id'],
                    'state_id'        => $validated['state_id'],
                    'municipality_id' => $validated['municipality_id'],
                    'start_date'      => $validated['start_date'],
                    'end_date'        => $validated['end_date'],
                    'location'        => $validated['location'],
                ]
            ));

            $schedule->admins()->attach(auth()->id());

            $userId = $validated['student_id'] ?? null;

            if (!empty($validated['distribuidor_id'])) {

                $user = User::firstOrCreate(
                    [
                        'name' => $validated['name'],
                        'razon_social' => $validated['razon_social'],
                    ],
                    [
                        'type_user'   => User::Student,
                        'type_person' => User::Moral,
                    ]
                );

                $userId = $user->id;
            }

            $reservation = Reservation::create([
                'course_id'   => $validated['course_id'],
                'student_id'   => $userId,
                'distribuidor_id' => $validated['distribuidor_id'] ?? null,
                'schedule_id' => $schedule->id,
                'status'      => Reservation::STATUS_PENDING,
            ]);

            return response()->json([
                'success'     => true,
                'mensaje'     => 'Horario y reserva para invitado creados correctamente.',
                'schedule'    => $schedule,
                'reservation' => $reservation,
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'success'  => false,
                'error'    => 'Error de validación.',
                'errors'   => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error'   => 'Error al crear el horario y reserva.',
                'mensaje' => $e->getMessage(),
            ], 500);
        }
    }

    public function storeDemo(Request $request)
    {
        try {
            $validated = $request->validate([
                'instructor_id' => 'required|exists:users,id',
                'reference_id'  => 'required|integer',
                'start_date'    => 'required|date_format:Y-m-d',
                'end_date'    => 'required|date_format:Y-m-d',
            ], [
                'instructor_id.required' => 'El master driver es obl igatorio.',
                'instructor_id.exists'   => 'El master driver seleccionado no existe.',
                'reference_id.required'  => 'El ID de referencia es obligatorio.',
                'start_date.required'    => 'La fecha de inicio es obligatoria.',
                'start_date.date_format' => 'La fecha de inicio debe tener el formato AAAA-MM-DD',
                'end_date.required'    => 'La fecha fin es obligatoria.',
                'end_date.date_format' => 'La fecha fin debe tener el formato AAAA-MM-DD',
            ]);

            $startDate = Carbon::createFromFormat('Y-m-d', $validated['start_date'])->startOfDay();
            $endDate   = Carbon::createFromFormat('Y-m-d', $validated['end_date'])->endOfDay();

            $existingInstructorAssignment = EventsSchedule::where('instructor_id', $validated['instructor_id'])
                ->where(function ($query) use ($startDate, $endDate) {
                    $query->whereBetween('start_date', [$startDate, $endDate])
                        ->orWhereBetween('end_date', [$startDate, $endDate])
                        ->orWhere(function ($q) use ($startDate, $endDate) {
                            $q->where('start_date', '<=', $startDate)
                                ->where('end_date', '>=', $endDate);
                        });
                })
                ->exists();

            if ($existingInstructorAssignment) {
                return response()->json([
                    'success' => false,
                    'error' => 'Este instructor ya está asignado a un curso o demo en esas fechas.',
                ], 422);
            }

            $existingSchedulesCount = EventsSchedule::whereIn('event_type', ['curso', 'demo'])
                ->whereDate('start_date', $startDate->toDateString())
                ->count();

            if ($existingSchedulesCount >= 3) {
                return response()->json([
                    'success' => false,
                    'error'   => 'Solo se pueden registrar hasta 3 horarios para este demo en la misma fecha.',
                ], 422);
            }

            if ($startDate->lt(Carbon::today())) {
                return response()->json([
                    'success' => false,
                    'error'   => 'No puedes agendar una demo en una fecha pasada.',
                ], 422);
            }

            if ($endDate->lt($startDate)) {
                return response()->json([
                    'success' => false,
                    'error'   => 'La fecha fin no puede ser anterior a la fecha de inicio.',
                ], 422);
            }

            $schedule = EventsSchedule::create([
                'instructor_id' => $validated['instructor_id'],
                'reference_id'  => $validated['reference_id'],
                'start_date'    => $startDate->toDateTimeString(),
                'end_date'      => $endDate->toDateTimeString(),
                'event_type'    => 'demo',
            ]);

            return response()->json([
                'success'  => true,
                'mensaje'  => 'Horario de demo creado correctamente.',
                'schedule' => $schedule,
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'error'   => 'Error de validación.',
                'errors'  => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error'   => 'Error al crear el horario.',
                'mensaje' => $e->getMessage(),
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $validated = $request->validate([
                'course_id'       => 'required|exists:courses,id',
                'state_id'        => 'required|exists:states,id',
                'municipality_id' => 'required|exists:municipalities,id',
                'start_date'      => 'required|date_format:Y-m-d H:i:s',
                'location'        => 'required|string|max:255',
            ], [
                'course_id.required'       => 'El ID del curso es obligatorio.',
                'course_id.exists'         => 'El curso seleccionado no existe.',
                'state_id.required'        => 'El estado es obligatorio.',
                'state_id.exists'          => 'El estado seleccionado no existe.',
                'municipality_id.required' => 'El municipio es obligatorio.',
                'municipality_id.exists'   => 'El municipio seleccionado no existe.',
                'start_date.required'      => 'La fecha de inicio es obligatoria.',
                'start_date.date_format'   => 'La fecha de inicio debe tener el formato AAAA-MM-DD HH:MM:SS.',
                'location.required'        => 'La ubicación es obligatoria.',
                'location.string'          => 'La ubicación debe ser una cadena de texto.',
                'location.max'             => 'La ubicación no debe exceder los 255 caracteres.',
            ]);

            $schedule = EventsSchedule::findOrFail($id);
            $date = Carbon::parse($validated['start_date']);
            $now  = Carbon::now();

            $existingSchedulesCount = EventsSchedule::where('course_id', $validated['course_id'])
                ->whereDate('start_date', $date->toDateString())
                ->where('id', '!=', $schedule->id)
                ->count();

            if ($existingSchedulesCount >= 6) {
                return response()->json([
                    'success' => false,
                    'error'   => 'Solo se pueden registrar hast 6 horarios para este curso en la misma fecha.',
                ], 422);
            }

            if ($date->lt($now)) {
                return response()->json([
                    'success' => false,
                    'error' => 'No puedes agendar en una fecha u hora pasada.'
                ], 422);
            }

            $oneHourLater = $now->copy()->addHour();
            if ($date->lt($oneHourLater)) {
                return response()->json([
                    'success' => false,
                    'error' => 'No puedes agendar dentro de la próxima hora.'
                ], 422);
            }

            $schedule->update($validated);

            $reservation = Reservation::where('schedule_id', $schedule->id)->first();
            if ($reservation) {
                $reservation->update([
                    'course_id' => $validated['course_id'],
                    'status'    => Reservation::STATUS_PENDING,
                ]);
            }

            $url = getBaseUrl();

            $courseOwner = $schedule->course->user;
            if ($courseOwner && $courseOwner->email) {
                Mail::to($courseOwner->email)->send(new HorarioActualizado($schedule, $reservation, $url));
            }

            return response()->json([
                'success'     => true,
                'mensaje'     => 'Horario y reserva actualizados correctamente.',
                'schedule'    => $schedule,
                'reservation' => $reservation ? $reservation->load(['student', 'course', 'schedule']) : null,
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'error'   => 'Error de validación.',
                'errors'  => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error'   => 'Error al actualizar el horario y reserva.',
                'mensaje' => $e->getMessage(),
            ], 500);
        }
    }

    public function assignInstructor(Request $request, $scheduleId)
    {
        try {
            $validated = $request->validate([
                'instructor_id' => 'required|exists:users,id',
            ], [
                'instructor_id.required' => 'El ID del instructor es obligatorio.',
                'instructor_id.exists' => 'El instructor no existe.',
            ]);

            $schedule = EventsSchedule::with('reservations.student', 'course')->findOrFail($scheduleId);

            if (!$schedule) {
                return response()->json(['error' => 'No existe ese horario con ese id.'], 404);
            }

            $startDate = \Carbon\Carbon::parse($schedule->start_date);
            $fecha = $startDate->toDateString();
            $hora = $startDate->format('H');

            $hourExpression = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'sqlite'
                ? "CAST(strftime('%H', start_date) AS INTEGER) = ?"
                : 'HOUR(start_date) = ?';

            $existingAssignment = EventsSchedule::where('instructor_id', $validated['instructor_id'])
                ->where('id', '<>', $schedule->id)
                ->whereDate('start_date', $fecha)
                ->whereRaw($hourExpression, [(int) $hora])
                ->exists();

            if ($existingAssignment) {
                return response()->json([
                    'error' => 'Este instructor ya está asignado a un curso o demo en este día y hora.',
                ], 422);
            }

            $schedule->instructor_id = $validated['instructor_id'];
            $schedule->save();

            $reservation = $schedule->reservations->first();
            $url = getBaseUrl();

            $instructor = $schedule->instructor;
            if ($instructor && $instructor->email) {
                Mail::to($instructor->email)->send(new Instructor($schedule, $reservation, $url));
            }

            return response()->json([
                'mensaje' => 'Instructor asignado y notificaciones enviadas correctamente.',
                'schedule' => $schedule,
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'error' => 'Error de validación',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Error al asignar el instructor',
                'mensaje' => $e->getMessage(),
            ], 500);
        }
    }

    public function destroy($id)
    {
        try {
            $schedule = EventsSchedule::findOrFail($id);

            Reservation::where('schedule_id', $schedule->id)->delete();

            $schedule->delete();

            return response()->json([
                'success' => true,
                'mensaje' => 'Horario y reservas asociadas eliminados correctamente.'
            ], 200);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'error'   => 'El horario no existe.',
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error'   => 'Error al eliminar el horario.',
                'mensaje' => $e->getMessage(),
            ], 500);
        }
    }
}
