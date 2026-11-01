<?php

namespace App;

use App\SkiSchool\Filters\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lesson extends Model
{

    use HasFactory, Filterable, SoftDeletes;

    const TYPE_PAID = 'paid';
    const TYPE_UNPAID = 'unpaid';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'from', 'to', 'name', 'type', 'price', 'persons_count', 'status', 'note', 'instructor_id', 'client_id'
    ];

    /**
     * Exclude lessons which only block the instructor's time ("time off").
     */
    public function scopeExcludeTimeOff($query)
    {
        return $query->whereHas('client', function ($client) {
            $client->where('name', '<>', config('skischool.free_time_client_name'));
        });
    }

    public function instructor()
    {
        return $this->belongsTo(Instructor::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function payout()
    {
        return $this->hasOneThrough(Payout::class, LessonPayout::class, 'lesson_id', 'id', 'id', 'payout_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasManyThrough
     */
    public function messages() {
        return $this->hasManyThrough(Message::class, LessonMessage::class, 'lesson_id', 'id', 'id', 'message_id');
    }

    public function changes() {
        return $this->hasMany(LessonChange::class);
    }
}
