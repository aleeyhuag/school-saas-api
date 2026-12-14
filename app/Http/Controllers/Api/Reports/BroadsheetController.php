<?php

namespace App\Http\Controllers\Api\Reports;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\TermResultApproval;
use App\Services\ReportTraitService;
use App\Services\ResultService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * A printable, landscape class broadsheet: every student down the side, every
 * subject across the top, with totals, average and class position. The
 * Excel export gives the detailed CA / exam breakdown; this is the one-page
 * summary that gets pinned on a notice board or filed.
 */
class BroadsheetController extends Controller
{
    public function __construct(protected ResultService $results) {}

    public function show(int $schoolClassId)
    {
        $user = Auth::user();
        request()->validate([
            'term_id' => ['required', 'integer', Rule::exists('terms', 'id')->where('school_id', $user->school_id)],
        ]);

        $class = SchoolClass::with('school')->findOrFail($schoolClassId);

        if (! $user->hasRole(['proprietor', 'principal', 'exam_officer'])) {
            $isClassTeacher = TeacherAssignment::where('user_id', $user->id)
                ->where('school_class_id', $schoolClassId)
                ->where('is_class_teacher', true)
                ->exists();
            abort_unless($isClassTeacher, 403, 'Only this class\'s class teacher or school management can print its broadsheet.');
        }

        $term = Term::with('academicSession')->findOrFail((int) request()->input('term_id'));
        $results = $this->results->computeClassTermResults($schoolClassId, $term->id);
        $approved = TermResultApproval::where('school_class_id', $schoolClassId)->where('term_id', $term->id)->exists();

        $students = Student::where('school_class_id', $schoolClassId)
            ->orderBy('last_name')->orderBy('first_name')->get();

        // Subject columns: every subject anyone in the class has a score for, A-Z.
        $subjectNames = collect($results)
            ->flatMap(fn ($r) => collect($r['subjects'])->pluck('subject_name'))
            ->unique()->sort()->values();

        $rows = $students->map(function ($student) use ($results, $subjectNames) {
            $result = $results[$student->id] ?? null;
            $byName = $result ? collect($result['subjects'])->keyBy('subject_name') : collect();

            return [
                'name' => $student->full_name,
                // Each cell: the total score, and whether that subject's grade is a fail (shown in red).
                'scores' => $subjectNames->map(fn ($n) => [
                    'value' => $byName->get($n)['total_score'] ?? null,
                    'fail' => ReportTraitService::isFailGrade($byName->get($n)['grade'] ?? null),
                ])->all(),
                'grand_total' => $result['grand_total'] ?? null,
                'average' => $result['overall_average'] ?? null,
                'position' => $result['overall_position'] ?? null,
            ];
        })->sort(fn ($a, $b) => [$a['position'] ?? PHP_INT_MAX, $a['name']] <=> [$b['position'] ?? PHP_INT_MAX, $b['name']])
            ->values();

        // Class average per subject (only students who have a score in it).
        $subjectAverages = $subjectNames->map(function ($n, $i) use ($rows) {
            $vals = $rows->pluck('scores.'.$i.'.value')->filter(fn ($v) => $v !== null);

            return $vals->isEmpty() ? null : round($vals->avg(), 1);
        })->all();

        $pdf = Pdf::loadView('reports.broadsheet', [
            'school' => $class->school,
            'class' => $class,
            'term' => $term,
            'approved' => $approved,
            'subjectNames' => $subjectNames,
            'rows' => $rows,
            'subjectAverages' => $subjectAverages,
        ])->setPaper('a4', 'landscape');

        return $pdf->download(str($class->full_name)->slug().'-broadsheet.pdf');
    }
}
