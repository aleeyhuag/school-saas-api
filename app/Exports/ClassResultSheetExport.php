<?php

namespace App\Exports;

use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\SubjectScore;
use App\Services\AttendanceService;
use App\Services\ReportTraitService;
use App\Services\ResultService;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/**
 * One sheet per class. Wide format: one row per student, with a full
 * CA/Assignment/Exam/Total/Grade block of columns for EACH subject
 * the class takes — built for audit review (a reviewer can verify
 * the underlying components, not just the final total), not just a
 * quick summary.
 */
class ClassResultSheetExport implements FromArray, WithHeadings, WithTitle, WithEvents
{
    protected array $subjects;

    /** Spreadsheet positions [rowIndex, columnIndex] (0-based, within array()) of Total/Grade cells that are an F — shown in red. */
    protected array $failCells = [];

    public function __construct(
        protected SchoolClass $schoolClass,
        protected int $termId,
        protected ResultService $resultService,
        protected AttendanceService $attendanceService,
        protected ?string $sheetTitle = null,
    ) {
        $this->subjects = $this->schoolClass->subjects()->orderBy('name')->get()->all();
    }

    /** The score columns this school uses (CA 1..3, Assignment, Exam). */
    protected function components(): array
    {
        return $this->resultService->componentsFor((int) $this->schoolClass->school_id);
    }

    public function title(): string
    {
        return $this->sheetTitle ?? self::safeTitle($this->schoolClass->full_name);
    }

    /**
     * Excel sheet names: at most 31 characters, and none of \ / ? * [ ] :
     * A class called "JSS 1/A" used to make the WHOLE workbook fail to build.
     */
    public static function safeTitle(string $name): string
    {
        $clean = str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $name);
        $clean = trim(preg_replace('/\s+/', ' ', $clean), " '");
        $clean = mb_substr($clean, 0, 28);

        return $clean !== '' ? $clean : 'Class';
    }

    public function headings(): array
    {
        $headings = ['Student Name', 'Admission No.'];

        foreach ($this->subjects as $subject) {
            foreach ($this->components() as $component) {
                $headings[] = "{$subject->name} - {$component['label']} (/{$component['weight']})";
            }
            $headings[] = "{$subject->name} - Total";
            $headings[] = "{$subject->name} - Grade";
        }

        $headings[] = 'Grand Total';
        $headings[] = 'Average';
        $headings[] = 'Position';
        $headings[] = 'Attendance %';

        return $headings;
    }

    public function registerEvents(): array
    {
        return [
            // Runs after the rows are written: red, bold Total + Grade cells for every F.
            AfterSheet::class => function (AfterSheet $event) {
                foreach ($this->failCells as [$rowIndex, $columnIndex]) {
                    $cell = Coordinate::stringFromColumnIndex($columnIndex + 1).($rowIndex + 2); // row 1 = headings
                    $font = $event->sheet->getDelegate()->getStyle($cell)->getFont();
                    $font->setBold(true);
                    $font->getColor()->setARGB('FFB91C1C');
                }
            },
        ];
    }

    public function array(): array
    {
        $this->failCells = [];

        $students = Student::where('school_class_id', $this->schoolClass->id)
            ->orderBy('first_name')
            ->get();

        $overall = $this->resultService->computeOverallPosition($this->schoolClass->id, $this->termId);

        $scoresByStudentSubject = SubjectScore::where('school_class_id', $this->schoolClass->id)
            ->where('term_id', $this->termId)
            ->get()
            ->groupBy('student_id');

        // Attendance for the whole class in one query (not one per student).
        $attendanceByStudent = $this->attendanceService->summariesFor($students->pluck('id')->all(), $this->termId);

        $rows = [];

        foreach ($students as $student) {
            $row = [$student->full_name, $student->admission_number];

            $studentScores = $scoresByStudentSubject->get($student->id, collect())->keyBy('subject_id');

            foreach ($this->subjects as $subject) {
                $score = $studentScores->get($subject->id);

                if (! $score) {
                    // One dash per score column, plus Total and Grade.
                    array_push($row, ...array_fill(0, count($this->components()) + 2, '—'));
                    continue;
                }

                $computed = $this->resultService->computeSubjectResult($score);
                foreach ($this->components() as $component) {
                    $row[] = ($computed[$component['key']]['score'] ?? null) === null
                        ? '—'
                        : $computed[$component['key']]['weighted'];
                }
                $row[] = $computed['total_score'];
                $row[] = $computed['grade'] ?? '—';

                if (ReportTraitService::isFailGrade($computed['grade'] ?? null)) {
                    // The Total and Grade cells just added are the last two in this row.
                    $this->failCells[] = [count($rows), count($row) - 2];
                    $this->failCells[] = [count($rows), count($row) - 1];
                }
            }

            $studentOverall = $overall->get($student->id);
            $attendance = $attendanceByStudent[$student->id] ?? null;

            $row[] = $studentOverall['grand_total'] ?? '—';
            $row[] = $studentOverall['average'] ?? '—';
            $row[] = $studentOverall['position'] ?? '—';
            $row[] = $attendance['attendance_percentage'] ?? '—';

            $rows[] = $row;
        }

        return $rows;
    }
}
