<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One pending "results published" announcement for a class and term.
 * Deliberately has no school scope: it is read by the scheduled command,
 * which runs without a logged-in user.
 */
class ResultPublishNotice extends Model
{
    protected $fillable = [
        'school_id', 'school_class_id', 'term_id', 'school_name',
        'status', 'sent_count', 'error', 'processed_at',
    ];

    protected $casts = ['processed_at' => 'datetime'];
}
