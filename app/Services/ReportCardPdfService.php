<?php

namespace App\Services;

use App\Models\ReportCardComment;
use App\Models\Student;
use App\Models\Term;
use App\Models\TermResultApproval;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Builds the actual PDF binary for one student's report card. Used
 * both for a single download (ReportCardController::show) and inside
 * a class-wide ZIP (ReportCardController::classBulk) — the caller
 * decides what to do with the returned Pdf object (stream, save to a
 * temp path for zipping, etc.), this service only builds it.
 */
class ReportCardPdfService
{
    public function __construct(
        protected ResultService $resultService,
        protected AttendanceService $attendanceService,
        protected ReportTraitService $traits,
    ) {}

    /** School logos already converted for embedding — reused for every card in a class bundle. */
    protected array $logoCache = [];

    /** Principal signatures, likewise (Patch 15). */
    protected array $signatureCache = [];

    /**
     * $prefetch lets a caller that builds many cards (the class bundle) hand in what it
     * already loaded once for the whole class, instead of this method re-querying it
     * for every student. Keys: student, term, result, approved, principal_comment,
     * template (the school's report-card style), traits (this student's skills & behaviour).
     * Called with no $prefetch it behaves exactly as before.
     */
    public function build(int $studentId, int $termId, array $prefetch = [])
    {
        $student = $prefetch['student'] ?? Student::with('schoolClass', 'school')->findOrFail($studentId);
        $term = $prefetch['term'] ?? Term::with('academicSession')->findOrFail($termId);

        $result = $prefetch['result'] ?? $this->resultService->computeStudentTermResult(
            $studentId,
            $student->school_class_id,
            $termId
        );

        $attendance = $this->attendanceService->summaryFor($studentId, $termId);

        $isApproved = $prefetch['approved'] ?? TermResultApproval::where('school_class_id', $student->school_class_id)
            ->where('term_id', $termId)
            ->exists();

        // Only a remark the principal has APPLIED is printed.
        $principalComment = array_key_exists('principal_comment', $prefetch)
            ? $prefetch['principal_comment']
            : ReportCardComment::where('student_id', $studentId)
                ->where('term_id', $termId)
                ->where('is_applied', true)
                ->value('comment');

        // Patch 13: the school's chosen style, its skills & behaviour ratings and grading key.
        $schoolId = (int) $student->school_id;
        $template = $prefetch['template'] ?? $this->traits->templateFor($schoolId);
        $traitGroups = array_key_exists('traits', $prefetch)
            ? $prefetch['traits']
            : $this->traits->groupsForStudent($schoolId, $studentId, $termId);

        $gradeKey = $this->traits->gradeKeyFor($schoolId);
        // Shrinks the card just enough to stay on one A4 page (see ReportTraitService::densityFor).
        // Patch 17: the student's passport-style photo, printed top-right (omitted when there is none).
        $studentPhoto = $this->studentPhotoDataUri($student);
        $density = $this->traits->densityFor($template, $result, $traitGroups, $principalComment ? (string) $principalComment : null, (bool) $isApproved, $studentPhoto !== null);

        return Pdf::loadView($this->traits->viewFor($template), [
            'student' => $student,
            'school' => $student->school,
            'schoolLogoDataUri' => $this->cachedLogo($student->school),
            'signature' => $this->cachedSignature($student->school),
            'studentPhoto' => $studentPhoto,
            'term' => $term,
            'result' => $result,
            'attendance' => $attendance,
            'isApproved' => $isApproved,
            'principalComment' => $principalComment,
            'traitGroups' => $traitGroups,
            'ratingScale' => ReportTraitService::RATING_SCALE,
            'gradeKey' => $gradeKey,
            'density' => $density,
        ])->setPaper('a4', 'portrait');
    }

    /**
     * The principal's signature (the same image printed on ID cards), ready to embed:
     * ['uri' => data URI, 'width' => px, 'height' => px], or null when none is uploaded
     * or it can't be read — the card then simply shows a blank signature line.
     */
    protected function cachedSignature($school): ?array
    {
        $key = $school->id;
        if (! array_key_exists($key, $this->signatureCache)) {
            $uri = $this->publicImageDataUri($school->principal_signature_path ?? null, 500);
            $size = $uri ? @getimagesizefromstring((string) base64_decode(substr($uri, strpos($uri, ',') + 1))) : false;
            $this->signatureCache[$key] = ($uri && $size && $size[0] > 0 && $size[1] > 0)
                ? ['uri' => $uri, 'width' => (int) $size[0], 'height' => (int) $size[1]]
                : null;
        }

        return $this->signatureCache[$key];
    }

    /**
     * The student's photo, cropped to a 4:5 portrait and shrunk to a small JPEG so it adds only a
     * few KB to each PDF. Student photos live on the private disk (older ones on public).
     * The processed copy is cached for a few days — a whole class of cards re-reads the same
     * photos, and every read is a round trip to cloud storage. A new upload gets a new
     * path / updated_at, so it is picked up automatically. Returns null if there is no photo
     * or it can't be read: the card is then simply printed without one.
     */
    protected function studentPhotoDataUri($student): ?string
    {
        $path = $student->photo_path ?? null;
        if (! $path) {
            return null;
        }

        $key = 'report-card-photo:'.md5($path.'|'.($student->updated_at?->timestamp ?? 0));

        return Cache::remember($key, now()->addDays(3), function () use ($path) {
            foreach (['private', 'public'] as $diskName) {
                try {
                    $bytes = Storage::disk($diskName)->get($path);
                    if (! $bytes) {
                        continue;
                    }
                    $uri = $this->portraitJpegDataUri($bytes, 224, 280);
                    if ($uri) {
                        return $uri;
                    }
                } catch (\Throwable $e) {
                    Log::warning('Could not read a student photo for the report card', [
                        'disk' => $diskName, 'path' => $path, 'error' => $e->getMessage(),
                    ]);
                }
            }

            return null;
        });
    }

    /** Centre-crops (keeping the top, so heads aren't cut off) to the given ratio and returns a JPEG data URI. */
    protected function portraitJpegDataUri(string $bytes, int $width, int $height): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            // Without GD only a ready-made JPEG can be embedded as is.
            $info = @getimagesizefromstring($bytes);

            return ($info && ($info['mime'] ?? '') === 'image/jpeg') ? 'data:image/jpeg;base64,'.base64_encode($bytes) : null;
        }

        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            return null;
        }

        try {
            $sw = imagesx($source);
            $sh = imagesy($source);
            if ($sw < 1 || $sh < 1) {
                return null;
            }

            $target = $width / $height;
            $cropW = $sw;
            $cropH = $sh;
            $cropX = 0;
            $cropY = 0;
            if (($sw / $sh) > $target) {            // too wide: trim the sides equally
                $cropW = (int) round($sh * $target);
                $cropX = (int) floor(($sw - $cropW) / 2);
            } else {                                // too tall: trim mostly from the bottom
                $cropH = (int) round($sw / $target);
                $cropY = (int) floor(($sh - $cropH) * 0.2);
            }

            $canvas = imagecreatetruecolor($width, $height);
            imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
            imagecopyresampled($canvas, $source, 0, 0, $cropX, $cropY, $width, $height, $cropW, $cropH);

            ob_start();
            imagejpeg($canvas, null, 85);
            $jpeg = ob_get_clean();
            imagedestroy($canvas);

            return $jpeg ? 'data:image/jpeg;base64,'.base64_encode($jpeg) : null;
        } catch (\Throwable $e) {
            return null;
        } finally {
            imagedestroy($source);
        }
    }

    protected function cachedLogo($school): ?string
    {
        $key = $school->id;
        if (! array_key_exists($key, $this->logoCache)) {
            $this->logoCache[$key] = $this->schoolLogoDataUri($school);
        }

        return $this->logoCache[$key];
    }

    /**
     * DomPDF can embed JPEG directly, but PNG/WebP rendering requires GD.
     * Keep report-card generation independent of a developer's local GD
     * setup when the logo itself is the only image: use the original JPEG
     * when possible, otherwise convert to JPEG when GD is available, and
     * omit the logo rather than making an otherwise valid report fail.
     * Production still verifies GD at image/PDF level via the Docker build.
     */
    protected function schoolLogoDataUri($school): ?string
    {
        return $this->publicImageDataUri($school->logo_path ?? null, 900);
    }

    /** Reads an image from the public disk and returns it as a data URI DomPDF can embed (see above). */
    protected function publicImageDataUri(?string $path, int $max): ?string
    {
        if (! $path) {
            return null;
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            return null;
        }

        try {
            $bytes = $disk->get($path);
            if ($bytes === '' || $bytes === null) {
                return null;
            }

            $mime = null;
            if (function_exists('finfo_open')) {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = $finfo ? finfo_buffer($finfo, $bytes) : false;
                if ($finfo) {
                    finfo_close($finfo);
                }
            }

            if ($mime === 'image/jpeg' || $mime === 'image/jpg') {
                return 'data:image/jpeg;base64,'.base64_encode($bytes);
            }

            if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg')) {
                return null;
            }

            $source = @imagecreatefromstring($bytes);
            if ($source === false) {
                return null;
            }

            $width = imagesx($source);
            $height = imagesy($source);
            $scale = min(1, $max / max($width, $height));
            $targetWidth = max(1, (int) round($width * $scale));
            $targetHeight = max(1, (int) round($height * $scale));
            $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefill($canvas, 0, 0, $white);
            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

            ob_start();
            imagejpeg($canvas, null, 88);
            $jpeg = ob_get_clean();
            imagedestroy($source);
            imagedestroy($canvas);

            return $jpeg ? 'data:image/jpeg;base64,'.base64_encode($jpeg) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
