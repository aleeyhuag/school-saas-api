<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** A 1-5 rating of one student on one trait for one term. */
class ReportCardTraitRating extends Model
{
    use BelongsToSchool;

    protected $table = 'report_card_trait_ratings';

    protected $fillable = [
        'school_id', 'school_class_id', 'term_id', 'student_id', 'trait_id', 'rating', 'rated_by',
    ];
}
