<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    public const Admin = 1;

    public const Instructor = 2;

    public const Student = 3;

    public const Fisica = 4;

    public const Moral = 5;

    public const SubAdmin = 6;

    public const Corporativo = 7;

    protected $fillable = [
        'external_rh_id',
        'name',
        'first_last_name',
        'second_last_name',
        'email',
        'password',
        'type_user',
        'phone',
        'collaborator_number',
        'type_person',
        'birth_date',
        'curp',
        'rfc',
        'razon_social',
        'representante_legal',
        'domicilio_fiscal',
        'user_id',
        'position',
        'url',
        'category_id',
        'estado',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
        'deleted_at',
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
        ];
    }

    public function imageProfile()
    {
        return $this->morphOne(Image::class, 'imageable');
    }

    public function courses()
    {
        return $this->hasMany(Course::class, 'user_id', 'id');
    }

    public function reservations()
    {
        return $this->hasMany(Reservation::class, 'student_id', 'id');
    }

    public function favoriteCourses()
    {
        return $this->belongsToMany(Course::class, 'courses_users_favorites', 'user_id', 'course_id')
            ->withTimestamps();
    }

    public function eventSchedules()
    {
        return $this->belongsToMany(EventsSchedule::class, 'event_schedule_user', 'user_id', 'events_schedule_id')
            ->withTimestamps();
    }
}
