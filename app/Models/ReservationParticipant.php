<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ReservationParticipant extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'reservation_participants';

    protected $fillable = [
        'reservation_id',
        'reservation_import_id',
        'participant_number',
        'full_name',
        'email',
        'phone',
        'company',
        'position',
        'training_topic',
        'evaluation_status',
        'attendance',
        'grade',
        'approval_status',
        'certificate_generated',
        'notes',
    ];

    protected $appends = [
        'computed_status',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected $casts = [
        'participant_number' => 'integer',
        'evaluation_status' => 'integer',
        'attendance' => 'boolean',
        'grade' => 'float',
        'certificate_generated' => 'boolean',
    ];

    public function reservation()
    {
        return $this->belongsTo(Reservation::class);
    }

    public function reservationImport()
    {
        return $this->belongsTo(ReservationImport::class);
    }

    /*
    |--------------------------------------------------------------------------
    | SCOPES
    |--------------------------------------------------------------------------
    */

    public function scopePending($query)
    {
        return $query->where('evaluation_status', 0);
    }

    public function scopeSent($query)
    {
        return $query->where('evaluation_status', 1);
    }

    public function scopeAnswered($query)
    {
        return $query->where('evaluation_status', 2);
    }

    public function scopeWithAttendance($query)
    {
        return $query->where('attendance', true);
    }

    /*
    |--------------------------------------------------------------------------
    | ACCESSORS
    |--------------------------------------------------------------------------
    */

    public function getEvaluationStatusTextAttribute()
    {
        return match ($this->evaluation_status) {
            0 => 'Pendiente',
            1 => 'Enviada',
            2 => 'Respondida',
            default => 'Desconocido',
        };
    }

    public function getComputedStatusAttribute(): string
    {
        if ($this->grade !== null && $this->grade !== '') {
            return ((float) $this->grade >= 8.0) ? 'Aprobado' : 'No aprobado';
        }

        if (!empty($this->approval_status)) {
            $normalized = mb_strtolower(trim($this->approval_status));
            if (str_contains($normalized, 'no aprobado') || str_contains($normalized, 'reprobado')) {
                return 'No aprobado';
            }
            if (str_contains($normalized, 'aprobado')) {
                return 'Aprobado';
            }
        }

        return 'Sin calificar';
    }
}
