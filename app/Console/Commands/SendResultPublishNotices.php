<?php

namespace App\Console\Commands;

use App\Models\ResultPublishNotice;
use App\Models\Student;
use App\Models\Term;
use App\Notifications\ResultPublishedNotification;
use Illuminate\Console\Command;
use Throwable;

/**
 * Sends the "results published" email + in-app notification to every student
 * and guardian of a class whose results were just approved.
 *
 * Runs from the scheduler every few minutes (routes/console.php), the same way
 * the marketing batches do, because this deployment has no always-on queue
 * worker. Doing it here instead of inside the Approve request is what keeps the
 * Approve button fast.
 */
class SendResultPublishNotices extends Command
{
    protected $signature = 'results:send-publish-notices {--limit=3 : How many classes to announce per run}';

    protected $description = 'Send the results-published notifications for newly approved classes';

    public function handle(): int
    {
        // A run that died half-way would otherwise sit as "processing" forever. Mark it
        // failed rather than re-send to families who may already have been told.
        ResultPublishNotice::where('status', 'processing')
            ->where('updated_at', '<', now()->subMinutes(30))
            ->update(['status' => 'failed', 'error' => 'Interrupted while sending.']);

        $ids = ResultPublishNotice::where('status', 'pending')
            ->orderBy('id')
            ->limit(max(1, (int) $this->option('limit')))
            ->pluck('id');

        foreach ($ids as $id) {
            // Claim it atomically so two overlapping runs can never send the same one twice.
            $claimed = ResultPublishNotice::where('id', $id)->where('status', 'pending')
                ->update(['status' => 'processing', 'updated_at' => now()]);
            if (! $claimed) {
                continue;
            }

            $notice = ResultPublishNotice::find($id);
            $sent = 0;

            try {
                $termName = Term::withoutGlobalScopes()->find($notice->term_id)?->name ?? 'This term\'s';

                Student::withoutGlobalScopes()
                    ->where('school_class_id', $notice->school_class_id)
                    ->with(['user', 'guardians'])
                    ->get()
                    ->each(function ($student) use ($notice, $termName, &$sent) {
                        $notification = new ResultPublishedNotification($student->full_name, $termName, $notice->school_name);

                        collect([$student->user])->merge($student->guardians)->filter()->unique('id')
                            ->each(function ($recipient) use ($notification, &$sent) {
                                try {
                                    $recipient->notify($notification);
                                    $sent++;
                                } catch (Throwable $e) {
                                    report($e); // one bad address must not stop everyone else
                                }
                            });
                    });

                $notice->update(['status' => 'sent', 'sent_count' => $sent, 'processed_at' => now()]);
                $this->info("Notice {$id}: notified {$sent} people.");
            } catch (Throwable $e) {
                $notice->update(['status' => 'failed', 'sent_count' => $sent, 'error' => substr($e->getMessage(), 0, 500)]);
                report($e);
                $this->error("Notice {$id} failed: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
