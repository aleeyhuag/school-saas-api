<?php

namespace App\Http\Controllers\Api\Reports;

use App\Http\Controllers\Controller;
use App\Models\ReportCardTrait;
use App\Services\AuditLogService;
use App\Services\ReportTraitService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The school's report-card style and its list of skills & behaviour traits.
 * Proprietor / Principal / Exam Officer only (route group).
 */
class ReportCardSettingController extends Controller
{
    public function __construct(protected ReportTraitService $service) {}

    public function show()
    {
        return response()->json($this->payload());
    }

    public function updateTemplate(Request $request, AuditLogService $auditLogs)
    {
        $data = $request->validate([
            'template' => ['required', Rule::in(array_keys(ReportTraitService::TEMPLATES))],
        ]);

        $this->service->setTemplate((int) Auth::user()->school_id, $data['template']);

        $auditLogs->record($request, 'report_card_style_changed', 'Changed the report card style to '.$data['template'].'.', [
            'template' => $data['template'],
        ]);

        return response()->json($this->payload());
    }

    /**
     * Saves the whole trait list in the order sent. Items with an id are renamed /
     * moved; items without one are added (or switched back on if that name was
     * removed earlier); anything left out is switched off — never deleted, so
     * ratings already given are kept.
     */
    public function syncTraits(Request $request, AuditLogService $auditLogs)
    {
        $data = $request->validate([
            'traits' => ['present', 'array', 'max:30'],
            'traits.*.id' => ['nullable', 'integer'],
            'traits.*.name' => ['required', 'string', 'max:60'],
            'traits.*.category' => ['required', Rule::in(array_keys(ReportTraitService::CATEGORIES))],
        ]);

        $schoolId = (int) Auth::user()->school_id;
        $items = collect($data['traits'])->map(fn ($t) => [
            'id' => $t['id'] ?? null,
            'name' => trim(preg_replace('/\s+/', ' ', $t['name'])),
            'category' => $t['category'],
        ]);

        if ($items->contains(fn ($t) => $t['name'] === '')) {
            throw ValidationException::withMessages(['traits' => ['Every item needs a name.']]);
        }

        $lower = $items->map(fn ($t) => mb_strtolower($t['name']));
        if ($lower->count() !== $lower->unique()->count()) {
            throw ValidationException::withMessages(['traits' => ['Two items have the same name — each name must be different.']]);
        }

        DB::transaction(function () use ($items, $schoolId) {
            $existing = ReportCardTrait::withoutGlobalScopes()->where('school_id', $schoolId)->get();
            $byId = $existing->keyBy('id');
            $keptIds = [];

            foreach ($items->values() as $order => $item) {
                $row = ($item['id'] && $byId->has($item['id'])) ? $byId->get($item['id']) : null;

                if (! $row) {
                    // A name that was removed earlier is switched back on instead of colliding with it.
                    $row = $existing->first(fn ($t) => mb_strtolower($t->name) === mb_strtolower($item['name']));
                }

                // Renaming onto a name some OTHER row already holds would break the unique name rule.
                $clash = $existing->first(fn ($t) => mb_strtolower($t->name) === mb_strtolower($item['name'])
                    && (! $row || $t->id !== $row->id));
                if ($clash) {
                    throw ValidationException::withMessages([
                        'traits' => ["“{$item['name']}” was used before and has been removed — pick a different name."],
                    ]);
                }

                if ($row) {
                    $row->update([
                        'name' => $item['name'], 'category' => $item['category'],
                        'sort_order' => $order, 'is_active' => true,
                    ]);
                } else {
                    $row = ReportCardTrait::withoutGlobalScopes()->create([
                        'school_id' => $schoolId, 'name' => $item['name'], 'category' => $item['category'],
                        'sort_order' => $order, 'is_active' => true,
                    ]);
                    $existing->push($row);
                }
                $keptIds[] = $row->id;
            }

            ReportCardTrait::withoutGlobalScopes()
                ->where('school_id', $schoolId)
                ->whereNotIn('id', $keptIds ?: [0])
                ->update(['is_active' => false]);
        });

        $auditLogs->record($request, 'report_card_traits_updated', 'Updated the skills & behaviour list on the report card.', [
            'count' => $items->count(),
        ]);

        return response()->json($this->payload());
    }

    protected function payload(): array
    {
        $schoolId = (int) Auth::user()->school_id;
        $this->service->ensureDefaults($schoolId);

        return [
            'template' => $this->service->templateFor($schoolId),
            'templates' => $this->service->templatesForApi(),
            'categories' => collect(ReportTraitService::CATEGORIES)
                ->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'scale' => $this->service->scaleForApi(),
            'traits' => $this->service->activeTraits($schoolId)
                ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'category' => $t->category])->values(),
        ];
    }
}
