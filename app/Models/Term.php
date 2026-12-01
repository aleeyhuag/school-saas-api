<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Term extends Model
{
    use BelongsToSchool;

    protected $fillable = [
        'school_id', 'academic_session_id', 'name', 'start_date', 'end_date', 'is_current',
        'closing_date', 'next_term_begins',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'closing_date' => 'date',
        'next_term_begins' => 'date',
        'is_current' => 'boolean',
    ];

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }
}
