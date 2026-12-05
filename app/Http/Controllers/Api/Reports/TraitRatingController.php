<?php

namespace App\Http\Controllers\Api\Reports;

use App\Http\Controllers\Controller;
use App\Models\ReportCardTrait;
use App\Models\ReportCardTraitRating;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\TermResultApproval;
use App\Services\AuditLogService;
use App\Services\ReportTraitService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Entering each student's skills & behaviour ratings for a term.
 *
 * Who: the class teacher of that class, plus Proprietor / Principal / Exam Officer.
 * A class teacher can no longer change ratings once the class's results are
 * published (same moment the report cards become visible to parents);
 * management can always correct them.
 */
class TraitRatingController extends Controller
{
    public function __construct(protected ReportTraitService $service) {}

    public function index(Request $request)
    {
        [$class, $term] = $this->classAndTerm($request);
        $user = Auth::user();
        $schoolId = (int) $user->school_id;

        $this->service->ensureDefaults($schoolId);
        $traits = $this->service->activeTraits($schoolId);

        $students = Student::where('school_class_id', $class->id)
            ->orderBy('last_name')->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'admission_number']);

        $ratings = ReportCardTraitRating::where('school_class_id', $class->id)
            ->where('term_id', $term->id)
            ->get(['student_id', 'trait_id', 'rating'])
            ->groupBy('student_id');

        $approved = TermResultApproval::where('school_class_id', $class->id)->where('term_id', $term->id)->exists();

        return response()->json([
            'class' => ['id' => $class->id, 'name' => $class->full_name],
            'term' => ['id' => $term->id, 'name' => $term->name],
            'results_approved' => $approved,
            'can_edit' => $this->canEdit($user, $class->id, $approved),
            'scale' => $this->service->scaleForApi(),
            'traits' => $traits->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'category' => $t->category])->values(),
            'students' => $students->map(fn ($s) => [
                'student_id' => $s->id,
                'name' => $s->full_name,
                'admission_number' => $s->admission_number,
                'ratings' => ($ratings->get($s->id) ?? collect())->pluck('rating', 'trait_id'),
            ])->values(),
        ]);
    }

    public function save(Request $request, AuditLogService $auditLogs)
    {
        [$class, $term] = $this->classAndTerm($request);
        $user = Auth::user();

        $approved = TermResultApproval::where('school_class_id', $class->id)->where('term_id', $term->id)->exists();
        $this->assertAccess($user, $class->id);
        if (! $this->canEdit($user, $class->id, $approved)) {
            throw ValidationException::withMessages([
                'ratings' => ['This class\'s results are already published, so only school management can change skills & behaviour ratings now.'],
            ]);
        }

        $data = $request->validate([
            'ratings' => ['required', 'array', 'min:1', 'max:1500'],
            'ratings.*.student_id' => ['required', 'integer'],
            'ratings.*.trait_id' => ['required', 'integer'],
            'ratings.*.rating' => ['nullable', 'integer', 'between:1,5'],
        ]);

        $schoolId = (int) $user->school_id;
        $studentIds = Student::where('school_class_id', $class->id)->pluck('id')->flip();
        $traitIds = ReportCardTrait::where('is_active', true)->pluck('id')->flip();

        $upserts = [];
        $clears = [];
        $now = now();
        foreach ($data['ratings'] as $row) {
            if (! $studentIds->has($row['student_id']) || ! $traitIds->has($row['trait_id'])) {
                continue; // not in this class / not an active trait — ignore quietly
            }
            if ($row['rating'] === null) {
                $clears[] = $row;
                continue;
            }
            $upserts[] = [
                'school_id' => $schoolId,
                'school_class_id' => $class->id,
                'term_id' => $term->id,
                'student_id' => (int) $row['student_id'],
                'trait_id' => (int) $row['trait_id'],
                'rating' => (int) $row['rating'],
                'rated_by' => $user->id,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($upserts, $clears, $term) {
            foreach (array_chunk($upserts, 200) as $chunk) {
                ReportCardTraitRating::upsert($chunk, ['student_id', 'term_id', 'trait_id'], ['rating', 'rated_by', 'school_class_id', 'updated_at']);
            }
            foreach ($clears as $row) {
                ReportCardTraitRating::where('term_id', $term->id)
                    ->where('student_id', $row['student_id'])
                    ->where('trait_id', $row['trait_id'])
                    ->delete();
            }
        });

        $auditLogs->record($request, 'trait_ratings_saved', 'Saved skills & behaviour ratings for '.$class->full_name.'.', [
            'class_id' => $class->id, 'term_id' => $term->id, 'saved' => count($upserts), 'cleared' => count($clears),
        ]);

        return response()->json(['message' => 'Ratings saved.', 'saved' => count($upserts), 'cleared' => count($clears)]);
    }

    protected function classAndTerm(Request $request): array
    {
        $schoolId = (int) Auth::user()->school_id;
        $data = $request->validate([
            'school_class_id' => ['required', 'integer', Rule::exists('school_classes', 'id')->where('school_id', $schoolId)],
            'term_id' => ['required', 'integer', Rule::exists('terms', 'id')->where('school_id', $schoolId)],
        ]);

        $class = SchoolClass::findOrFail($data['school_class_id']);
        $term = Term::findOrFail($data['term_id']);
        $this->assertAccess(Auth::user(), $class->id);

        return [$class, $term];
    }

    protected function isManagement($user): bool
    {
        return $user->hasRole(['proprietor', 'principal', 'exam_officer']);
    }

    protected function assertAccess($user, int $classId): void
    {
        if ($this->isManagement($user)) {
            return;
        }

        $isClassTeacher = TeacherAssignment::where('user_id', $user->id)
            ->where('school_class_id', $classId)
            ->where('is_class_teacher', true)
            ->exists();

        if (! $isClassTeacher) {
            abort(403, 'Only this class\'s class teacher or school management can rate its students.');
        }
    }

    protected function canEdit($user, int $classId, bool $approved): bool
    {
        return $this->isManagement($user) || ! $approved;
    }
}
