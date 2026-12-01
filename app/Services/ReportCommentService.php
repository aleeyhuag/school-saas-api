<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Drafts the principal's remark for a report card from a student's results.
 *
 * Tries the Groq model first (see SkulagAiService for the same setup). If Groq
 * is not configured, is busy, or answers with something unusable, each remark
 * falls back to a built-in, rule-based sentence — so "Generate" always works.
 *
 * Privacy: only the student's first name is ever used (and it is swapped in
 * locally — the model is given the placeholder {{name}}), never a surname,
 * admission number or contact detail.
 */
class ReportCommentService
{
    private const API_URL = 'https://api.groq.com/openai/v1/chat/completions';

    public function isAiConfigured(): bool
    {
        return (bool) config('services.groq.key');
    }

    /**
     * The facts a remark is based on, from one student's result.
     *
     * @param  array  $result   a result from ResultService (computeClassTermResults)
     * @param  string $firstName
     * @param  string|null $gender 'male' | 'female' | null
     */
    public function summaryFor(array $result, string $firstName, ?string $gender, int $studentId): array
    {
        $subjects = collect($result['subjects'] ?? [])
            ->filter(fn ($s) => isset($s['total_score']))
            ->sortByDesc('total_score')
            ->values();

        $average = $result['overall_average'] ?? null;

        return [
            'id' => $studentId,
            'first_name' => $firstName,
            'gender' => in_array($gender, ['male', 'female'], true) ? $gender : null,
            'position' => $result['overall_position'] ?? null,
            'class_size' => $result['class_size'] ?? null,
            'average' => $average,
            'tier' => $this->tierFor($average),
            'subjects_taken' => $subjects->count(),
            'strongest' => $subjects->filter(fn ($s) => $s['total_score'] >= 60)->take(2)->pluck('subject_name')->all(),
            'weakest' => $subjects->filter(fn ($s) => $s['total_score'] < 50)->sortBy('total_score')->take(2)->pluck('subject_name')->all(),
            'failed_subjects' => $subjects->filter(fn ($s) => $s['total_score'] < 40)->count(),
        ];
    }

    public function tierFor(?float $average): string
    {
        if ($average === null) {
            return 'none';
        }

        return match (true) {
            $average >= 70 => 'excellent',
            $average >= 60 => 'very_good',
            $average >= 50 => 'good',
            $average >= 40 => 'fair',
            default => 'weak',
        };
    }

    /**
     * @param  array<int, array>  $summaries  from summaryFor()
     * @return array<int, array{comment: string, source: string}>  keyed by student id
     */
    public function generate(array $summaries): array
    {
        $out = [];
        $byId = collect($summaries)->keyBy('id');

        $aiComments = [];
        if ($this->isAiConfigured() && $byId->isNotEmpty()) {
            $aiComments = $this->askModel($byId->values()->all());
        }

        foreach ($byId as $id => $summary) {
            $ai = $aiComments[$id] ?? null;
            if ($ai !== null && $ai !== '') {
                $out[$id] = ['comment' => $ai, 'source' => 'ai'];
            } else {
                $out[$id] = ['comment' => $this->ruleBased($summary), 'source' => 'auto'];
            }
        }

        return $out;
    }

    // ---- Groq ----

    protected function askModel(array $summaries): array
    {
        $facts = collect($summaries)->map(fn ($s) => [
            'id' => $s['id'],
            'gender' => $s['gender'] ?? 'unknown',
            'position_in_class' => $s['position'],
            'class_size' => $s['class_size'],
            'average_percent' => $s['average'],
            'performance_level' => str_replace('_', ' ', $s['tier']),
            'subjects_taken' => $s['subjects_taken'],
            'strongest_subjects' => $s['strongest'],
            'subjects_needing_attention' => $s['weakest'],
        ])->values()->all();

        $system = <<<'TXT'
You write the Principal's remark that appears on a student's end-of-term report card in a Nigerian school.

For EVERY student in the list write exactly ONE remark of 18 to 35 words.
Rules:
- Use only the facts given. Never invent behaviour, attendance, health, family or personal details.
- Refer to the student only as {{name}} (it is replaced later), using he/she/his/her to match the gender; if the gender is "unknown", repeat {{name}} instead of a pronoun.
- Warm, professional and specific. Mention the class position only when it is in the top half of the class.
- For weaker performance be encouraging and constructive, never harsh or discouraging. Name the subjects needing attention when they are given.
- Plain English, no emojis, no quotation marks, no markdown.
- Make the remarks sound different from each other.

Reply with ONLY this JSON and nothing else:
{"comments":[{"id":<student id>,"comment":"<remark>"}]}
TXT;

        try {
            $response = Http::withToken(config('services.groq.key'))
                ->acceptJson()
                ->asJson()
                ->timeout(40)
                ->post(self::API_URL, [
                    'model' => config('services.groq.model', 'openai/gpt-oss-120b'),
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => json_encode($facts, JSON_UNESCAPED_UNICODE)],
                    ],
                    'reasoning_effort' => 'low',
                    'temperature' => 0.7,
                    'max_completion_tokens' => 1800,
                ]);

            if ($response->failed()) {
                Log::warning('Report comment AI request failed', ['status' => $response->status()]);

                return [];
            }

            $content = (string) data_get($response->json(), 'choices.0.message.content', '');
            $start = strpos($content, '{');
            $end = strrpos($content, '}');
            if ($start === false || $end === false) {
                return [];
            }

            $decoded = json_decode(substr($content, $start, $end - $start + 1), true);
            $out = [];
            foreach ((array) data_get($decoded, 'comments', []) as $row) {
                $id = (int) ($row['id'] ?? 0);
                $summary = collect($summaries)->firstWhere('id', $id);
                if ($summary && is_string($row['comment'] ?? null)) {
                    $clean = $this->clean($row['comment'], $summary['first_name']);
                    if ($clean !== '') {
                        $out[$id] = $clean;
                    }
                }
            }

            return $out;
        } catch (\Throwable $e) {
            Log::warning('Report comment AI call error', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /** Swap in the first name, strip stray markup, keep it a sensible length. */
    protected function clean(string $text, string $firstName): string
    {
        $text = str_replace(['{{name}}', '{{ name }}', '{name}', '[name]', '[Name]'], $firstName, $text);
        $text = trim(preg_replace('/\s+/', ' ', strip_tags($text)), " \t\n\r\0\x0B\"'");
        $text = preg_replace('/[*_`#]/', '', $text);

        if (str_contains($text, '{') || str_contains($text, '}')) {
            return '';
        }

        $text = Str::limit($text, 420, '');

        return preg_match('/[.!?]$/', $text) ? $text : $text.'.';
    }

    // ---- built-in fallback ----

    public function ruleBased(array $s): string
    {
        $name = $s['first_name'];
        $he = match ($s['gender']) { 'male' => 'He', 'female' => 'She', default => $name };
        $his = match ($s['gender']) { 'male' => 'his', 'female' => 'her', default => $name."'s" };
        $pos = $s['position'] ? $this->ordinal((int) $s['position']) : null;
        $n = $s['class_size'];
        $strong = $this->listOf($s['strongest']);
        $weak = $this->listOf($s['weakest']);

        $strongClause = $strong ? " with particularly strong work in {$strong}" : '';
        $weakSentence = $weak ? " More attention is needed in {$weak}." : '';
        $place = ($pos && $n) ? "finishing {$pos} in a class of {$n}" : 'with a creditable overall result';

        $variants = match ($s['tier']) {
            'excellent' => [
                "{$name} has had an outstanding term, {$place}{$strongClause}. {$he} should keep up this excellent standard.",
                "An excellent result from {$name}{$strongClause}. {$he} is a pleasure to teach, so keep up the hard work.",
                "{$name} has worked very hard this term and it shows, {$place}. Well done, and keep aiming high.",
            ],
            'very_good' => [
                "{$name} has produced a very good result this term{$strongClause}. With a little more effort {$he} can reach the very top.",
                "A very good performance from {$name}, {$place}. Keep working steadily and aim even higher next term.",
                "Well done, {$name}. This is a very good result{$strongClause}, and {$his} consistent effort is showing.",
            ],
            'good' => [
                "{$name} has achieved a good result this term{$strongClause}.{$weakSentence} More consistent effort will bring even better results.",
                "A good performance from {$name}. {$he} can do even better with extra practice and focus next term.{$weakSentence}",
                "{$name} has done well this term{$strongClause}. Keep working hard and aim higher.{$weakSentence}",
            ],
            'fair' => [
                "{$name} has made a fair effort this term, but there is room for improvement.{$weakSentence} With more focus {$he} can do much better.",
                "A fair result for {$name}. Extra reading and regular practice will help {$his} performance next term.{$weakSentence}",
                "{$name} can do better than this result. {$he} is encouraged to study harder and ask for help when needed.{$weakSentence}",
            ],
            'weak' => [
                "{$name} found this term difficult and needs more support and regular practice.{$weakSentence} With determination, {$he} can improve next term.",
                "This result is below what {$name} can achieve. Extra study at home and close follow-up will help.{$weakSentence} We believe in {$his} ability to improve.",
                "{$name} needs to put in much more effort next term.{$weakSentence} With support from home and school, {$he} can do better.",
            ],
            default => ["No scores have been entered for {$name} this term."],
        };

        return $variants[$s['id'] % count($variants)];
    }

    protected function listOf(array $items): string
    {
        $items = array_values(array_filter($items));

        return match (count($items)) {
            0 => '',
            1 => $items[0],
            default => $items[0].' and '.$items[1],
        };
    }

    protected function ordinal(int $n): string
    {
        $suffix = ($n % 100 >= 11 && $n % 100 <= 13) ? 'th' : match ($n % 10) { 1 => 'st', 2 => 'nd', 3 => 'rd', default => 'th' };

        return $n.$suffix;
    }
}
