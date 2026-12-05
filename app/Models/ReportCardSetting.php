<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Which report-card style a school uses. One row per school. */
class ReportCardSetting extends Model
{
    use BelongsToSchool;

    protected $fillable = ['school_id', 'template'];
}
