<?php

namespace App\Exports;

use App\Services\AttendanceService;
use App\Services\ResultService;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class SchoolResultsExport implements WithMultipleSheets
{
    /**
     * @param  \Illuminate\Support\Collection<int, \App\Models\SchoolClass>  $includedClasses
     * @param  string[]  $skippedClassNames
     */
    public function __construct(
        protected $includedClasses,
        protected int $termId,
        protected array $skippedClassNames,
        protected ResultService $resultService,
        protected AttendanceService $attendanceService,
    ) {}

    public function sheets(): array
    {
        // Two classes can end up with the same (shortened) sheet name, which Excel
        // does not allow — keep every name unique.
        $used = ['not yet approved'];
        $sheets = [];
        foreach ($this->includedClasses as $class) {
            $base = ClassResultSheetExport::safeTitle($class->full_name);
            $title = $base;
            $n = 2;
            while (in_array(mb_strtolower($title), $used, true)) {
                $suffix = ' '.$n++;
                $title = mb_substr($base, 0, 31 - mb_strlen($suffix)).$suffix;
            }
            $used[] = mb_strtolower($title);

            $sheets[] = new ClassResultSheetExport(
                $class, $this->termId, $this->resultService, $this->attendanceService, $title
            );
        }

        if (! empty($this->skippedClassNames)) {
            $sheets[] = new SkippedClassesSheetExport($this->skippedClassNames);
        }

        return $sheets;
    }
}
