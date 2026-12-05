<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/**
 * One skills / behaviour item a school rates its students on
 * (e.g. "Punctuality" under affective, "Handwriting" under psychomotor).
 * Removing a trait only deactivates it, so past ratings are never lost.
 */
class ReportCardTrait extends Model
{
    use BelongsToSchool;

    protected $table = 'report_card_traits';

    protected $fillable = ['school_id', 'name', 'category', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
