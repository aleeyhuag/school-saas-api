<?php

namespace App\Services;

use App\Models\GradeBoundary;
use App\Models\ReportCardSetting;
use App\Models\ReportCardTrait;
use App\Models\ReportCardTraitRating;

/**
 * Everything the report card needs beyond the scores: which style the school
 * uses, its skills & behaviour traits and each student's ratings, and the
 * grading key. Every query here filters by school_id itself because the
 * signed report-card download runs without a logged-in user (so the usual
 * school scoping does not apply).
 */
class ReportTraitService
{
    public const TEMPLATES = [
        'classic' => [
            'label' => 'Classic',
            'description' => 'Full score breakdown (CA, assignment, exam), subject positions and teacher comments.',
            'view' => 'reports.report-card',
        ],
        'tick' => [
            'label' => 'Tick-style',
            'description' => 'Compact scores with a grade remark, plus a ✓ grid for skills and behaviour, grading key and signature lines.',
            'view' => 'reports.report-card-tick',
        ],
        'comment' => [
            'label' => 'Comment style (Nursery / Primary)',
            'description' => 'No scores or positions — each subject shows a grade and a comment. Best for nursery and lower primary.',
            'view' => 'reports.report-card-comment',
        ],
    ];

    public const CATEGORIES = [
        'affective' => 'Affective Domain (Behaviour)',
        'psychomotor' => 'Psychomotor Skills',
    ];

    /** 5 = best. */
    public const RATING_SCALE = [
        5 => 'Excellent',
        4 => 'Very Good',
        3 => 'Good',
        2 => 'Fair',
        1 => 'Poor',
    ];

    public const DEFAULT_TRAITS = [
        'affective' => ['Punctuality', 'Neatness', 'Politeness', 'Honesty', 'Attentiveness', 'Self-control', 'Leadership', 'Relationship with others'],
        'psychomotor' => ['Handwriting', 'Fluency', 'Sports & Games', 'Drawing & Painting', 'Handling of tools', 'Musical skills'],
    ];

    protected array $templateCache = [];

    protected array $gradeKeyCache = [];

    public function scaleForApi(): array
    {
        $out = [];
        foreach (self::RATING_SCALE as $value => $label) {
            $out[] = ['value' => $value, 'label' => $label];
        }

        return $out;
    }

    public function templatesForApi(): array
    {
        $out = [];
        foreach (self::TEMPLATES as $key => $info) {
            $out[] = ['key' => $key, 'label' => $info['label'], 'description' => $info['description']];
        }

        return $out;
    }

    public function templateFor(int $schoolId): string
    {
        if (! array_key_exists($schoolId, $this->templateCache)) {
            $value = ReportCardSetting::withoutGlobalScopes()->where('school_id', $schoolId)->value('template');
            $this->templateCache[$schoolId] = isset(self::TEMPLATES[$value]) ? $value : 'classic';
        }

        return $this->templateCache[$schoolId];
    }

    public function viewFor(string $template): string
    {
        return (self::TEMPLATES[$template] ?? self::TEMPLATES['classic'])['view'];
    }

    public function setTemplate(int $schoolId, string $template): void
    {
        ReportCardSetting::withoutGlobalScopes()->updateOrCreate(
            ['school_id' => $schoolId],
            ['template' => $template]
        );
        unset($this->templateCache[$schoolId]);
    }

    /** A school's grade key, best grade first: [['grade','remark','min','max'], ...]. */
    public function gradeKeyFor(int $schoolId): array
    {
        if (! array_key_exists($schoolId, $this->gradeKeyCache)) {
            $this->gradeKeyCache[$schoolId] = GradeBoundary::withoutGlobalScopes()
                ->where('school_id', $schoolId)
                ->orderByDesc('min_score')
                ->get(['grade', 'remark', 'min_score', 'max_score'])
                ->map(fn ($g) => [
                    'grade' => $g->grade,
                    'remark' => $g->remark,
                    'min' => (float) $g->min_score,
                    'max' => (float) $g->max_score,
                ])->all();
        }

        return $this->gradeKeyCache[$schoolId];
    }

    /** Gives a brand-new school the usual list of traits so nobody starts from a blank page. */
    public function ensureDefaults(int $schoolId): void
    {
        if (ReportCardTrait::withoutGlobalScopes()->where('school_id', $schoolId)->exists()) {
            return;
        }

        $now = now();
        $rows = [];
        $order = 0;
        foreach (self::DEFAULT_TRAITS as $category => $names) {
            foreach ($names as $name) {
                $rows[] = [
                    'school_id' => $schoolId, 'name' => $name, 'category' => $category,
                    'sort_order' => $order++, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }
        // insertOrIgnore: two requests arriving together can never create duplicates (unique school_id + name).
        ReportCardTrait::withoutGlobalScopes()->insertOrIgnore($rows);
    }

    /** The school's active traits in display order. */
    public function activeTraits(int $schoolId)
    {
        return ReportCardTrait::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->where('is_active', true)
            ->orderBy('sort_order')->orderBy('id')
            ->get();
    }

    /**
     * One student's ratings grouped for printing:
     * ['Affective Domain (Behaviour)' => [['name' => .., 'rating' => 4], ..], ..]
     * Empty when the student has no ratings at all this term (so the section is left off the card).
     */
    public function groupsForStudent(int $schoolId, int $studentId, int $termId): array
    {
        $ratings = ReportCardTraitRating::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->where('student_id', $studentId)
            ->where('term_id', $termId)
            ->pluck('rating', 'trait_id')
            ->all();

        return $this->buildGroups($this->activeTraits($schoolId), $ratings);
    }

    /** Same, for a whole class at once: [studentId => groups]. Two queries in total. */
    public function groupsForClass(int $schoolId, int $schoolClassId, int $termId): array
    {
        $traits = $this->activeTraits($schoolId);
        $byStudent = ReportCardTraitRating::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->where('school_class_id', $schoolClassId)
            ->where('term_id', $termId)
            ->get(['student_id', 'trait_id', 'rating'])
            ->groupBy('student_id');

        $out = [];
        foreach ($byStudent as $studentId => $rows) {
            $out[(int) $studentId] = $this->buildGroups($traits, $rows->pluck('rating', 'trait_id')->all());
        }

        return $out;
    }

    protected function buildGroups($traits, array $ratings): array
    {
        if (empty($ratings)) {
            return [];
        }

        $groups = [];
        $any = false;
        foreach (self::CATEGORIES as $category => $heading) {
            $items = [];
            foreach ($traits->where('category', $category) as $trait) {
                $rating = $ratings[$trait->id] ?? null;
                $any = $any || $rating !== null;
                $items[] = ['name' => $trait->name, 'rating' => $rating !== null ? (int) $rating : null];
            }
            if ($items) {
                $groups[$heading] = $items;
            }
        }

        return $any ? $groups : [];
    }
}
