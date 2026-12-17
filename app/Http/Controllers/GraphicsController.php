<?php

namespace App\Http\Controllers;

use App\Models\categories;
use App\Models\Course;
use App\Models\Models;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use Carbon\Carbon;
use Illuminate\Http\Request;

class GraphicsController extends Controller
{
    public function countCategories()
    {
        $count = categories::count();

        return response()->json([
            'success' => true,
            'data' => $count,
        ], 200);
    }

    public function countCourse()
    {
        $count = Course::count();

        return response()->json([
            'success' => true,
            'data' => $count,
        ], 200);
    }

    public function countReservation()
    {
        $count = Reservation::count();

        return response()->json([
            'success' => true,
            'data' => $count,
        ], 200);
    }

    public function countModels()
    {
        $count = Models::count();

        return response()->json([
            'success' => true,
            'data' => $count,
        ], 200);
    }

    public function attendanceDashboard(Request $request)
    {
        try {
            $courseId = $request->query('course_id');
            $instructorId = $request->query('instructor_id');
            $distributor = $request->query('distributor');
            $trainingTopic = $request->query('training_topic');
            $dateFrom = $request->query('date_from');
            $dateTo = $request->query('date_to');

            // Opciones globales de filtros basadas en los datos existentes
            $allParticipantsForFilters = ReservationParticipant::with([
                'reservation.course:id,title',
                'reservation.schedule.instructor:id,name,first_last_name,second_last_name',
            ])->get();

            $coursesMap = [];
            $instructorsMap = [];
            $distributorsSet = [];
            $topicsSet = [];

            foreach ($allParticipantsForFilters as $p) {
                $course = $p->reservation?->course;
                if ($course) {
                    $coursesMap[$course->id] = [
                        'id' => $course->id,
                        'title' => $course->title,
                    ];
                }

                $inst = $p->reservation?->schedule?->instructor;
                if ($inst) {
                    $instName = trim("{$inst->name} {$inst->first_last_name} {$inst->second_last_name}");
                    $instructorsMap[$inst->id] = [
                        'id' => $inst->id,
                        'name' => $instName,
                    ];
                }

                if (!empty($p->company)) {
                    $distributorsSet[trim($p->company)] = true;
                }

                if (!empty($p->training_topic)) {
                    $topicsSet[trim($p->training_topic)] = true;
                }
            }

            // Consulta filtrada de participantes
            $participantsQuery = ReservationParticipant::with([
                'reservation.course:id,title,modality,duration',
                'reservation.student:id,name,first_last_name,second_last_name,razon_social',
                'reservation.imports',
                'reservation.schedule.instructor:id,name,first_last_name,second_last_name',
                'reservation.schedule.state:id,name',
                'reservation.schedule.municipality:id,name',
            ]);

            if (!empty($courseId)) {
                $participantsQuery->whereHas('reservation', function ($q) use ($courseId) {
                    $q->where('course_id', $courseId);
                });
            }

            if (!empty($instructorId)) {
                $participantsQuery->whereHas('reservation.schedule', function ($q) use ($instructorId) {
                    $q->where('instructor_id', $instructorId);
                });
            }

            if (!empty($distributor)) {
                $participantsQuery->where('company', $distributor);
            }

            if (!empty($trainingTopic)) {
                $participantsQuery->where('training_topic', $trainingTopic);
            }

            if (!empty($dateFrom)) {
                $participantsQuery->whereHas('reservation.schedule', function ($q) use ($dateFrom) {
                    $q->whereDate('start_date', '>=', $dateFrom);
                });
            }

            if (!empty($dateTo)) {
                $participantsQuery->whereHas('reservation.schedule', function ($q) use ($dateTo) {
                    $q->whereDate('start_date', '<=', $dateTo);
                });
            }

            $participantsCollection = $participantsQuery
                ->orderByDesc('id')
                ->get();

            // Reservaciones realizadas (status = 4) con los mismos filtros de curso/instructor/fecha
            $servedReservationsQuery = Reservation::with([
                'course:id,title,modality',
                'student:id,name,first_last_name,second_last_name,razon_social',
                'schedule.instructor:id,name,first_last_name,second_last_name',
                'schedule.state:id,name',
                'schedule.municipality:id,name',
                'imports',
            ])
                ->withCount('participants')
                ->where('status', Reservation::STATUS_SERVED);

            if (!empty($courseId)) {
                $servedReservationsQuery->where('course_id', $courseId);
            }
            if (!empty($instructorId)) {
                $servedReservationsQuery->whereHas('schedule', function ($q) use ($instructorId) {
                    $q->where('instructor_id', $instructorId);
                });
            }
            if (!empty($dateFrom)) {
                $servedReservationsQuery->whereHas('schedule', function ($q) use ($dateFrom) {
                    $q->whereDate('start_date', '>=', $dateFrom);
                });
            }
            if (!empty($dateTo)) {
                $servedReservationsQuery->whereHas('schedule', function ($q) use ($dateTo) {
                    $q->whereDate('start_date', '<=', $dateTo);
                });
            }

            $servedReservations = $servedReservationsQuery
                ->orderByDesc('id')
                ->get();

            $completedCoursesCount = $servedReservations->count();
            $coursesWithAttendanceCount = $servedReservations->where('participants_count', '>', 0)->count();
            $coursesPendingAttendanceCount = max(0, $completedCoursesCount - $coursesWithAttendanceCount);

            // Cálculo de KPIs y agregaciones para gráficas
            $totalParticipants = $participantsCollection->count();
            $approvedCount = 0;
            $notApprovedCount = 0;
            $pendingGradeCount = 0;
            $gradesSum = 0.0;
            $gradesCount = 0;
            $uniqueDistributors = [];

            $byCourse = [];
            $byDistributor = [];
            $byTopic = [];
            $byInstructor = [];
            $monthlyTrend = [];

            $monthNamesEs = [
                1 => 'Ene', 2 => 'Feb', 3 => 'Mar', 4 => 'Abr',
                5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago',
                9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dic',
            ];

            $participantsFormatted = [];

            foreach ($participantsCollection as $p) {
                $status = $p->computed_status;
                $isApproved = $status === 'Aprobado';
                $isNotApproved = $status === 'No aprobado';
                $isPending = !$isApproved && !$isNotApproved;

                if ($isApproved) {
                    $approvedCount++;
                } elseif ($isNotApproved) {
                    $notApprovedCount++;
                } else {
                    $pendingGradeCount++;
                }

                if ($p->grade !== null) {
                    $gradesSum += (float) $p->grade;
                    $gradesCount++;
                }

                $reservation = $p->reservation;
                $schedule = $reservation?->schedule;
                $course = $reservation?->course;
                $latestImport = $reservation?->imports?->sortByDesc('id')->first();
                $meta = $latestImport?->sheet_metadata ?? [];

                $courseTitle = $course?->title ?? ($meta['course_name'] ?? 'Sin curso');
                $distributorName = !empty($p->company)
                    ? trim($p->company)
                    : ($reservation?->student?->razon_social ?: 'Sin distribuidor');
                $topicName = !empty($p->training_topic)
                    ? trim($p->training_topic)
                    : 'General';

                if (!empty($p->company)) {
                    $uniqueDistributors[mb_strtolower(trim($p->company))] = true;
                }

                $inst = $schedule?->instructor;
                $instructorName = $inst
                    ? trim("{$inst->name} {$inst->first_last_name} {$inst->second_last_name}")
                    : ($meta['instructor_name'] ?? 'Sin instructor');

                // Agregación por curso
                if (!isset($byCourse[$courseTitle])) {
                    $byCourse[$courseTitle] = [
                        'course_title' => $courseTitle,
                        'total' => 0,
                        'approved' => 0,
                        'not_approved' => 0,
                        'pending' => 0,
                        'grade_sum' => 0.0,
                        'grade_count' => 0,
                    ];
                }
                $byCourse[$courseTitle]['total']++;
                if ($isApproved) $byCourse[$courseTitle]['approved']++;
                elseif ($isNotApproved) $byCourse[$courseTitle]['not_approved']++;
                else $byCourse[$courseTitle]['pending']++;
                if ($p->grade !== null) {
                    $byCourse[$courseTitle]['grade_sum'] += (float) $p->grade;
                    $byCourse[$courseTitle]['grade_count']++;
                }

                // Agregación por distribuidor
                if (!isset($byDistributor[$distributorName])) {
                    $byDistributor[$distributorName] = [
                        'distributor' => $distributorName,
                        'total' => 0,
                        'approved' => 0,
                        'not_approved' => 0,
                        'pending' => 0,
                        'grade_sum' => 0.0,
                        'grade_count' => 0,
                    ];
                }
                $byDistributor[$distributorName]['total']++;
                if ($isApproved) $byDistributor[$distributorName]['approved']++;
                elseif ($isNotApproved) $byDistributor[$distributorName]['not_approved']++;
                else $byDistributor[$distributorName]['pending']++;
                if ($p->grade !== null) {
                    $byDistributor[$distributorName]['grade_sum'] += (float) $p->grade;
                    $byDistributor[$distributorName]['grade_count']++;
                }

                // Agregación por tema / capacitación
                if (!isset($byTopic[$topicName])) {
                    $byTopic[$topicName] = [
                        'topic' => $topicName,
                        'total' => 0,
                        'approved' => 0,
                        'not_approved' => 0,
                        'pending' => 0,
                        'grade_sum' => 0.0,
                        'grade_count' => 0,
                    ];
                }
                $byTopic[$topicName]['total']++;
                if ($isApproved) $byTopic[$topicName]['approved']++;
                elseif ($isNotApproved) $byTopic[$topicName]['not_approved']++;
                else $byTopic[$topicName]['pending']++;
                if ($p->grade !== null) {
                    $byTopic[$topicName]['grade_sum'] += (float) $p->grade;
                    $byTopic[$topicName]['grade_count']++;
                }

                // Agregación por instructor
                if (!isset($byInstructor[$instructorName])) {
                    $byInstructor[$instructorName] = [
                        'instructor_name' => $instructorName,
                        'total' => 0,
                        'approved' => 0,
                        'not_approved' => 0,
                        'pending' => 0,
                        'grade_sum' => 0.0,
                        'grade_count' => 0,
                        'schedules' => [],
                    ];
                }
                $byInstructor[$instructorName]['total']++;
                if ($isApproved) $byInstructor[$instructorName]['approved']++;
                elseif ($isNotApproved) $byInstructor[$instructorName]['not_approved']++;
                else $byInstructor[$instructorName]['pending']++;
                if ($p->grade !== null) {
                    $byInstructor[$instructorName]['grade_sum'] += (float) $p->grade;
                    $byInstructor[$instructorName]['grade_count']++;
                }
                if ($schedule?->id) {
                    $byInstructor[$instructorName]['schedules'][$schedule->id] = true;
                }

                // Tendencia mensual
                $refDate = $schedule?->start_date
                    ? Carbon::parse($schedule->start_date)
                    : ($reservation?->reserved_at ? Carbon::parse($reservation->reserved_at) : null);

                if ($refDate) {
                    $mKey = $refDate->format('Y-m');
                    $mLabel = ($monthNamesEs[(int) $refDate->format('n')] ?? $refDate->format('M')) . ' ' . $refDate->format('Y');
                    if (!isset($monthlyTrend[$mKey])) {
                        $monthlyTrend[$mKey] = [
                            'month_key' => $mKey,
                            'label' => $mLabel,
                            'total' => 0,
                            'approved' => 0,
                            'not_approved' => 0,
                            'pending' => 0,
                        ];
                    }
                    $monthlyTrend[$mKey]['total']++;
                    if ($isApproved) $monthlyTrend[$mKey]['approved']++;
                    elseif ($isNotApproved) $monthlyTrend[$mKey]['not_approved']++;
                    else $monthlyTrend[$mKey]['pending']++;
                }

                $locationParts = array_filter([
                    $schedule?->location,
                    $schedule?->municipality?->name,
                    $schedule?->state?->name,
                ]);
                $locationDisplay = !empty($meta['location_text'])
                    ? $meta['location_text']
                    : implode(', ', $locationParts);

                $dateDisplay = !empty($meta['date_text'])
                    ? $meta['date_text']
                    : ($schedule?->start_date ? Carbon::parse($schedule->start_date)->format('d/m/Y') : '');

                $participantsFormatted[] = [
                    'id' => $p->id,
                    'participant_number' => $p->participant_number,
                    'full_name' => $p->full_name,
                    'company' => $p->company,
                    'distributor_display' => $distributorName,
                    'position' => $p->position,
                    'training_topic' => $p->training_topic,
                    'grade' => $p->grade,
                    'computed_status' => $status,
                    'email' => $p->email,
                    'phone' => $p->phone,
                    'reservation_id' => $p->reservation_id,
                    'schedule_id' => $schedule?->id,
                    'course_id' => $course?->id,
                    'course_title' => $courseTitle,
                    'modality' => $meta['modality'] ?? ($course?->modality ? ucfirst($course->modality) : 'Presencial'),
                    'instructor_id' => $inst?->id,
                    'instructor_name' => $instructorName,
                    'start_date' => $schedule?->start_date,
                    'end_date' => $schedule?->end_date,
                    'date_display' => $dateDisplay,
                    'location_display' => $locationDisplay,
                ];
            }

            $finalizeGroup = function (array $items, int $limit = 8) {
                usort($items, fn ($a, $b) => $b['total'] <=> $a['total']);
                $slice = array_slice($items, 0, $limit);
                return array_map(function ($item) {
                    $item['avg_grade'] = $item['grade_count'] > 0
                        ? round($item['grade_sum'] / $item['grade_count'], 2)
                        : null;
                    if (isset($item['schedules'])) {
                        $item['courses_count'] = count($item['schedules']);
                        unset($item['schedules']);
                    }
                    unset($item['grade_sum'], $item['grade_count']);
                    return $item;
                }, $slice);
            };

            ksort($monthlyTrend);

            $evaluatedCount = $approvedCount + $notApprovedCount;
            $approvalRate = $evaluatedCount > 0
                ? round(($approvedCount / $evaluatedCount) * 100, 1)
                : 0.0;
            $averageGrade = $gradesCount > 0
                ? round($gradesSum / $gradesCount, 2)
                : null;

            // Resumen de sesiones recientes realizadas (con o sin lista subida)
            $recentSessions = $servedReservations->take(12)->map(function ($res) {
                $sched = $res->schedule;
                $inst = $sched?->instructor;
                $latestImport = $res->imports?->sortByDesc('id')->first();
                $meta = $latestImport?->sheet_metadata ?? [];
                $locParts = array_filter([
                    $sched?->location,
                    $sched?->municipality?->name,
                    $sched?->state?->name,
                ]);

                return [
                    'reservation_id' => $res->id,
                    'schedule_id' => $sched?->id,
                    'course_title' => $res->course?->title ?? ($meta['course_name'] ?? 'Curso'),
                    'modality' => $meta['modality'] ?? ucfirst((string) ($res->course?->modality ?? 'Presencial')),
                    'instructor_name' => $inst
                        ? trim("{$inst->name} {$inst->first_last_name} {$inst->second_last_name}")
                        : ($meta['instructor_name'] ?? 'Sin asignar'),
                    'client_name' => $res->student?->razon_social
                        ?: trim("{$res->student?->name} {$res->student?->first_last_name}")
                        ?: 'Sin cliente',
                    'date_display' => $meta['date_text']
                        ?? ($sched?->start_date ? Carbon::parse($sched->start_date)->format('d/m/Y') : 'Sin fecha'),
                    'location_display' => $meta['location_text'] ?? implode(', ', $locParts),
                    'participants_count' => (int) $res->participants_count,
                    'has_attendance_list' => ((int) $res->participants_count) > 0,
                ];
            })->values();

            $distributorsList = array_keys($distributorsSet);
            sort($distributorsList);
            $topicsList = array_keys($topicsSet);
            sort($topicsList);

            return response()->json([
                'success' => true,
                'general_counts' => [
                    'categories' => categories::count(),
                    'courses' => Course::count(),
                    'reservations' => Reservation::count(),
                    'models' => Models::count(),
                    'reservations_by_status' => [
                        'pending' => Reservation::where('status', Reservation::STATUS_PENDING)->count(),
                        'confirmed' => Reservation::where('status', Reservation::STATUS_CONFIRMED)->count(),
                        'canceled' => Reservation::where('status', Reservation::STATUS_CANCELED)->count(),
                        'served' => Reservation::where('status', Reservation::STATUS_SERVED)->count(),
                    ],
                ],
                'kpis' => [
                    'total_participants' => $totalParticipants,
                    'approved_count' => $approvedCount,
                    'not_approved_count' => $notApprovedCount,
                    'pending_grade_count' => $pendingGradeCount,
                    'evaluated_count' => $evaluatedCount,
                    'approval_rate' => $approvalRate,
                    'average_grade' => $averageGrade,
                    'unique_distributors' => count($uniqueDistributors),
                    'completed_courses_count' => $completedCoursesCount,
                    'courses_with_attendance_count' => $coursesWithAttendanceCount,
                    'courses_pending_attendance_count' => $coursesPendingAttendanceCount,
                ],
                'charts' => [
                    'status_breakdown' => [
                        'labels' => ['Aprobados (≥ 8)', 'No aprobados (< 8)', 'Sin calificar'],
                        'values' => [$approvedCount, $notApprovedCount, $pendingGradeCount],
                    ],
                    'by_course' => $finalizeGroup(array_values($byCourse), 8),
                    'by_distributor' => $finalizeGroup(array_values($byDistributor), 8),
                    'by_training_topic' => $finalizeGroup(array_values($byTopic), 8),
                    'by_instructor' => $finalizeGroup(array_values($byInstructor), 8),
                    'monthly_trend' => array_values($monthlyTrend),
                ],
                'participants' => $participantsFormatted,
                'recent_sessions' => $recentSessions,
                'filter_options' => [
                    'courses' => array_values($coursesMap),
                    'instructors' => array_values($instructorsMap),
                    'distributors' => $distributorsList,
                    'training_topics' => $topicsList,
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener analítica de asistencia: ' . $e->getMessage(),
            ], 500);
        }
    }
}
