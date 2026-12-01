<?php

namespace App\Http\Controllers\Api\Reports;

use App\Http\Controllers\Controller;
use App\Models\ReportCardComment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Term;
use App\Models\TermResultApproval;
use App\Services\AuditLogService;
use App\Services\ReportCommentService;
use App\Services\ResultService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * The principal's report-card remarks: see every student's class position,
 * generate a draft remark from their results, edit it, and APPLY it so it
 * is printed on the report card. Also holds the term's "school closes" and
 * "next term begins" dates that the report card shows.
 *
 * Proprietor / Principal only (route group).
 */
class ReportCommentController extends Controller
{
    public function __construct(
        protected ResultService $results,
        protected ReportCommentService $comments,
    ) {}

    /** The class table: position, totals, and each student's remark (if any). */
    public function index(Request $request)
    {
        [$class, $term] = $this->classAndTerm($request);

        $students = Student::where('school_class_id', $class->id)
            ->orderBy('last_name')->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'admission_number', 'gender']);

        $results = $this->results->computeClassTermResults($class->id, $term->id);
        $saved = ReportCardComment::where('school_class_id', $class->id)
            ->where('term_id', $term->id)
            ->get()
            ->keyBy('student_id');

        $rows = $students->map(function ($student) use ($results, $saved) {
            $result = $results[$student->id] ?? null;
            $comment = $saved->get($student->id);
            $average = $result['overall_average'] ?? null;

            return [
                'student_id' => $student->id,
                'name' => $student->full_name,
                'admission_number' => $student->admission_number,
                'has_scores' => $result !== null,
                'position' => $result['overall_position'] ?? null,
                'grand_total' => $result ? $result['grand_total'] : null,
                'average' => $average,
                'tier' => $this->comments->tierFor($average),
                'subjects_taken' => $result ? count($result['subjects']) : 0,
                'comment' => $comment?->comment,
                'source' => $comment?->source,
                'is_applied' => (bool) $comment?->is_applied,
                'applied_at' => $comment?->applied_at?->toIso8601String(),
            ];
        })->sort(function ($a, $b) {
            // Best position first; students with no scores last, then by name.
            return [$a['position'] ?? PHP_INT_MAX, $a['name']] <=> [$b['position'] ?? PHP_INT_MAX, $b['name']];
        })->values();

        return response()->json([
            'class' => ['id' => $class->id, 'name' => $class->full_name],
            'term' => $this->termPayload($term),
            'results_approved' => TermResultApproval::where('school_class_id', $class->id)->where('term_id', $term->id)->exists(),
            'ai_configured' => $this->comments->isAiConfigured(),
            'students' => $rows,
        ]);
    }

    /**
     * Draft remarks for a few students at a time (the page sends 8 per request
     * so a big class never hits a time limit). Drafts only — nothing reaches
     * a report card until applied. A remark the principal has already applied
     * is never replaced by generating again.
     */
    public function generate(Request $request, AuditLogService $auditLogs)
    {
        [$class, $term] = $this->classAndTerm($request);

        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1', 'max:10'],
            'student_ids.*' => ['integer', 'distinct'],
            'mode' => ['nullable', Rule::in(['missing', 'all'])],
        ]);
        $mode = $data['mode'] ?? 'missing';

        // The Groq call can take a while; PHP's default limit is 30 seconds.
        set_time_limit(120);

        $students = Student::where('school_class_id', $class->id)
            ->whereIn('id', $data['student_ids'])
            ->get(['id', 'first_name', 'last_name', 'gender'])
            ->keyBy('id');

        $results = $this->results->computeClassTermResults($class->id, $term->id);
        $existing = ReportCardComment::where('term_id', $term->id)
            ->whereIn('student_id', $students->keys())
            ->get()
            ->keyBy('student_id');

        $skipped = [];
        $summaries = [];
        foreach ($data['student_ids'] as $studentId) {
            $student = $students->get($studentId);
            if (! $student) {
                $skipped[] = ['student_id' => $studentId, 'reason' => 'Not a student of this class.'];
                continue;
            }
            if (! isset($results[$studentId])) {
                $skipped[] = ['student_id' => $studentId, 'reason' => 'No scores entered yet.'];
                continue;
            }
            $current = $existing->get($studentId);
            if ($current?->is_applied) {
                $skipped[] = ['student_id' => $studentId, 'reason' => 'Already applied — edit it by hand to change it.'];
                continue;
            }
            if ($current && $mode === 'missing') {
                $skipped[] = ['student_id' => $studentId, 'reason' => 'Already has a draft.'];
                continue;
            }

            $summaries[] = $this->comments->summaryFor($results[$studentId], $student->first_name, $student->gender, $studentId);
        }

        $generated = $summaries ? $this->comments->generate($summaries) : [];

        $saved = [];
        foreach ($generated as $studentId => $item) {
            $row = ReportCardComment::updateOrCreate(
                ['student_id' => $studentId, 'term_id' => $term->id],
                [
                    'school_id' => Auth::user()->school_id,
                    'school_class_id' => $class->id,
                    'comment' => $item['comment'],
                    'source' => $item['source'],
                    'is_applied' => false,
                    'applied_by' => null,
                    'applied_at' => null,
                ]
            );
            $saved[] = $this->commentPayload($row);
        }

        if ($saved) {
            $auditLogs->record($request, 'report_comments_generated', count($saved).' principal remark draft(s) generated.', [
                'school_class_id' => $class->id,
                'term_id' => $term->id,
            ]);
        }

        return response()->json(['comments' => $saved, 'skipped' => $skipped]);
    }

    /**
     * Save edited remarks, either as drafts (apply = false) or applied to the
     * report card (apply = true). A blank remark removes it.
     */
    public function save(Request $request, AuditLogService $auditLogs)
    {
        [$class, $term] = $this->classAndTerm($request);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:80'],
            'items.*.student_id' => ['required', 'integer', 'distinct'],
            'items.*.comment' => ['nullable', 'string', 'max:600'],
            'items.*.apply' => ['required', 'boolean'],
        ]);

        $classStudentIds = Student::where('school_class_id', $class->id)
            ->whereIn('id', collect($data['items'])->pluck('student_id'))
            ->pluck('id')
            ->all();

        $existing = ReportCardComment::where('term_id', $term->id)
            ->whereIn('student_id', $classStudentIds)
            ->get()
            ->keyBy('student_id');

        $saved = [];
        $removed = [];
        $applied = 0;
        $user = Auth::user();

        foreach ($data['items'] as $item) {
            $studentId = (int) $item['student_id'];
            if (! in_array($studentId, $classStudentIds, true)) {
                continue;
            }

            $text = trim(preg_replace('/\s+/', ' ', (string) ($item['comment'] ?? '')));
            $current = $existing->get($studentId);

            if ($text === '') {
                if ($current) {
                    $current->delete();
                    $removed[] = $studentId;
                }
                continue;
            }

            $changed = ! $current || $current->comment !== $text;
            $apply = (bool) $item['apply'];

            $row = ReportCardComment::updateOrCreate(
                ['student_id' => $studentId, 'term_id' => $term->id],
                [
                    'school_id' => $user->school_id,
                    'school_class_id' => $class->id,
                    'comment' => $text,
                    // Text the principal changed is theirs now, wherever it started.
                    'source' => $changed ? 'manual' : ($current->source ?? 'manual'),
                    'is_applied' => $apply,
                    'applied_by' => $apply ? $user->id : null,
                    'applied_at' => $apply ? ($current?->is_applied && ! $changed ? $current->applied_at : now()) : null,
                ]
            );

            if ($apply) {
                $applied++;
            }
            $saved[] = $this->commentPayload($row);
        }

        if ($applied > 0) {
            $auditLogs->record($request, 'report_comments_applied', "Applied {$applied} principal remark(s) to report cards.", [
                'school_class_id' => $class->id,
                'term_id' => $term->id,
            ]);
        }

        return response()->json(['comments' => $saved, 'removed' => $removed, 'applied' => $applied]);
    }

    /** "School closes" and "Next term begins" for a term (shown on every report card). */
    public function termDates(Request $request, AuditLogService $auditLogs)
    {
        $schoolId = Auth::user()->school_id;

        $rules = [
            'term_id' => ['required', 'integer', Rule::exists('terms', 'id')->where(fn ($q) => $q->where('school_id', $schoolId))],
            'closing_date' => ['nullable', 'date'],
            'next_term_begins' => ['nullable', 'date'],
        ];
        if ($request->filled('closing_date')) {
            $rules['next_term_begins'][] = 'after:closing_date';
        }
        $data = $request->validate($rules, [
            'next_term_begins.after' => 'The next term must begin after the school closes.',
        ]);

        $term = Term::with('academicSession')->findOrFail($data['term_id']);
        $term->update([
            'closing_date' => $data['closing_date'] ?? null,
            'next_term_begins' => $data['next_term_begins'] ?? null,
        ]);

        $auditLogs->record($request, 'term_dates_updated', 'Updated the school closing / next term dates.', ['term_id' => $term->id]);

        return response()->json($this->termPayload($term->fresh('academicSession')));
    }

    // ---- helpers ----

    protected function classAndTerm(Request $request): array
    {
        $schoolId = Auth::user()->school_id;

        $data = $request->validate([
            'school_class_id' => ['required', 'integer', Rule::exists('school_classes', 'id')->where(fn ($q) => $q->where('school_id', $schoolId))],
            'term_id' => ['required', 'integer', Rule::exists('terms', 'id')->where(fn ($q) => $q->where('school_id', $schoolId))],
        ]);

        return [
            SchoolClass::findOrFail($data['school_class_id']),
            Term::with('academicSession')->findOrFail($data['term_id']),
        ];
    }

    protected function termPayload(Term $term): array
    {
        return [
            'id' => $term->id,
            'name' => $term->name,
            'session' => $term->academicSession?->name,
            'start_date' => $term->start_date?->toDateString(),
            'end_date' => $term->end_date?->toDateString(),
            'closing_date' => $term->closing_date?->toDateString(),
            'next_term_begins' => $term->next_term_begins?->toDateString(),
        ];
    }

    protected function commentPayload(ReportCardComment $row): array
    {
        return [
            'student_id' => $row->student_id,
            'comment' => $row->comment,
            'source' => $row->source,
            'is_applied' => $row->is_applied,
            'applied_at' => $row->applied_at?->toIso8601String(),
        ];
    }
}
