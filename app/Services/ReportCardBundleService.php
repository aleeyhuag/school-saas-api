<?php

namespace App\Services;

use App\Models\Export;
use App\Models\ReportCardComment;
use App\Models\Student;
use App\Models\Term;
use App\Models\TermResultApproval;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Builds a class's report cards as a zip of PDFs, efficiently.
 *
 * The old way rebuilt everything per student (several queries each) and did the
 * whole class inside ONE request — on a hosted server with a request time limit
 * a class of 30+ students could not finish. Now:
 *   - everything that is the same for the whole class (results, positions,
 *     remarks, approval, the term) is loaded ONCE (context());
 *   - the bundle is built in short slices (advance()): each call adds as many
 *     PDFs as fit in a few seconds, saves progress, and the page keeps asking
 *     until it is done. Any size of class finishes, with a progress count.
 */
class ReportCardBundleService
{
    public function __construct(
        protected ReportCardPdfService $pdf,
        protected ResultService $results,
        protected ReportTraitService $traits,
    ) {}

    /** What is shared by every card in the class, loaded once. */
    public function context(int $schoolClassId, int $termId): array
    {
        $results = $this->results->computeClassTermResults($schoolClassId, $termId);
        $students = Student::with('schoolClass', 'school')
            ->where('school_class_id', $schoolClassId)
            ->orderBy('last_name')->orderBy('first_name')
            ->get();
        $schoolId = (int) ($students->first()?->school_id ?? 0);

        return [
            'term' => Term::with('academicSession')->findOrFail($termId),
            'students' => $students,
            // Patch 13: the school's style and every student's skills & behaviour, loaded once.
            'template' => $schoolId ? $this->traits->templateFor($schoolId) : 'classic',
            'traits' => $schoolId ? $this->traits->groupsForClass($schoolId, $schoolClassId, $termId) : [],
            'results' => $results,
            'comments' => ReportCardComment::where('school_class_id', $schoolClassId)
                ->where('term_id', $termId)
                ->where('is_applied', true)
                ->pluck('comment', 'student_id')
                ->all(),
            'approved' => TermResultApproval::where('school_class_id', $schoolClassId)
                ->where('term_id', $termId)
                ->exists(),
        ];
    }

    /** One student's report card as PDF bytes, using the shared context. */
    public function pdfFor(Student $student, array $context): string
    {
        return $this->pdf->build($student->id, $context['term']->id, [
            'student' => $student,
            'term' => $context['term'],
            'result' => $context['results'][$student->id]
                ?? $this->results->emptyResult($student->id, $context['term']->id, count($context['results'])),
            'approved' => $context['approved'],
            'principal_comment' => $context['comments'][$student->id] ?? null,
            'template' => $context['template'] ?? 'classic',
            'traits' => $context['traits'][$student->id] ?? [],
        ])->output();
    }

    /** A file name for a student's PDF that is unique inside the zip. */
    public function entryName(ZipArchive $zip, Student $student): string
    {
        $base = (string) Str::slug($student->full_name);
        $name = $base.'.pdf';
        $n = 2;
        while ($zip->locateName($name) !== false) {
            $name = $base.'-'.$n++.'.pdf';
        }

        return $name;
    }

    /**
     * Add the next few cards to the export's zip, save progress, and finish the
     * export when every student is in. Safe to call repeatedly.
     */
    public function advance(Export $export, int $budgetSeconds = 8): Export
    {
        $params = $export->params ?? [];
        $ids = $params['student_ids'] ?? [];
        $total = count($ids);
        $done = (int) ($params['done'] ?? 0);
        // The partial zip lives at a path derived from the export id (never sent to the browser).
        $zipPath = storage_path('app/private/tmp-exports/export-'.$export->id.'.zip');

        try {
            if ($done > 0 && ! is_file($zipPath)) {
                // The server restarted part-way through and lost the partial file.
                throw ValidationException::withMessages([
                    'export' => ['This export was interrupted — please start it again.'],
                ]);
            }

            $context = $this->context((int) $params['school_class_id'], (int) $params['term_id']);

            if (! $context['approved']) {
                throw ValidationException::withMessages([
                    'export' => ['This class\'s results are no longer approved — approve them again, then re-request the export.'],
                ]);
            }

            $students = $context['students']->keyBy('id');

            $dir = dirname($zipPath);
            if (! is_dir($dir)) {
                mkdir($dir, 0750, true);
            }

            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
                throw new \RuntimeException('Could not open the report card bundle for writing.');
            }

            $started = microtime(true);
            while ($done < $total && (microtime(true) - $started) < $budgetSeconds) {
                $student = $students->get($ids[$done]);
                if ($student) {
                    $zip->addFromString($this->entryName($zip, $student), $this->pdfFor($student, $context));
                }
                $done++;
            }
            $zip->close();

            $params['done'] = $done;

            if ($done < $total) {
                $export->update(['params' => $params]);

                return $export->fresh();
            }

            // Every card is in — store the finished file where it can be downloaded.
            $schoolClass = $students->first()?->schoolClass;
            $downloadName = Str::slug($schoolClass?->full_name ?? 'class').'-report-cards.zip';
            $relativePath = $this->store($export, $zipPath, $downloadName);

            $export->update([
                'params' => $params,
                'status' => 'completed',
                'file_path' => $relativePath,
                'file_name' => $downloadName,
                'completed_at' => now(),
            ]);
        } catch (ValidationException $e) {
            $this->fail($export, $zipPath, collect($e->errors())->flatten()->first() ?? $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Report card bundle failed', ['export_id' => $export->id, 'error' => $e->getMessage()]);
            $this->fail($export, $zipPath, 'Something went wrong while building the report cards. Please try again.');
        }

        return $export->fresh();
    }

    protected function fail(Export $export, ?string $zipPath, string $message): void
    {
        if ($zipPath && is_file($zipPath)) {
            @unlink($zipPath);
        }
        $export->update(['status' => 'failed', 'error_message' => $message]);
    }

    protected function store(Export $export, string $localPath, string $downloadName): string
    {
        $relativePath = 'exports/'.$export->id.'/'.$downloadName;
        $stream = fopen($localPath, 'r');
        if ($stream === false) {
            throw new \RuntimeException('Unable to read the generated export file for upload.');
        }

        try {
            Storage::disk('private')->put($relativePath, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
        @unlink($localPath);

        return $relativePath;
    }
}
