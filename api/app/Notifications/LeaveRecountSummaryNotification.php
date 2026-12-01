<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Notifications\Concerns\RespectsNotificationPreferences;
use App\Notifications\Contracts\BulkMail;
use App\Support\FrontendUrl;
use App\Support\HolidayLabel;
use App\Support\NotificationMessage;
use App\Support\ReaderDates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One notice to the people who administer leave across the organisation after
 * a run counted requests again (LVR-DAYS-10): what changed and by how much,
 * what it could not change and why, and what has already started and so was
 * left for them to look at. Capped at LIMIT lines, however many requests there
 * are; the in-app notice carries the counts.
 *
 * Bulk mail, under the existing `leave_changed` preference, like the notice to
 * each employee.
 */
class LeaveRecountSummaryNotification extends Notification implements BulkMail, ShouldQueue
{
    use Queueable, RespectsNotificationPreferences;

    /** The most request lines the email lists. */
    public const LIMIT = 50;

    /**
     * @param  list<array<string, mixed>>  $changed
     * @param  list<array<string, mixed>>  $skipped
     * @param  list<array<string, mixed>>  $started
     */
    public function __construct(
        private readonly int $year,
        private readonly array $changed,
        private readonly array $skipped,
        private readonly array $started,
        private readonly float $daysGivenBack,
    ) {}

    protected function preferenceType(): NotificationType
    {
        return NotificationType::LEAVE_CHANGED;
    }

    public function via(object $notifiable): array
    {
        return $this->filterChannels($notifiable, ['database', 'mail'], broadcast: true);
    }

    public function toArray(object $notifiable): array
    {
        return [
            'year' => $this->year,
            ...NotificationMessage::make('notification.inapp.leave_recount_summary', [
                'changed' => count($this->changed),
                'days' => self::number($this->daysGivenBack),
                'other' => count($this->skipped) + count($this->started),
            ]),
            'url' => '/leave',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $dates = ReaderDates::for($notifiable);
        $mail = (new MailMessage)
            ->subject(__('leave.recount.summary_subject'))
            ->line(__('leave.recount.summary_intro', ['year' => $this->year]))
            ->line(__('leave.recount.summary_totals', ['changed' => count($this->changed), 'days' => self::number($this->daysGivenBack)]));

        $room = self::LIMIT;
        $listed = 0;
        $total = count($this->changed) + count($this->skipped) + count($this->started);

        $running = array_values(array_filter($this->started, fn (array $l): bool => ! ($l['ended'] ?? false)));
        $taken = array_values(array_filter($this->started, fn (array $l): bool => (bool) ($l['ended'] ?? false)));

        foreach ([
            [__('leave.recount.summary_changed_heading'), $this->changed],
            [__('leave.recount.summary_skipped_heading'), $this->skipped],
            [__('leave.recount.summary_started_heading'), $running],
            [__('leave.recount.summary_ended_heading'), $taken],
        ] as [$heading, $lines]) {
            if ($lines === [] || $room <= 0) {
                continue;
            }

            $mail->line($heading);

            foreach (array_slice($lines, 0, $room) as $line) {
                $mail->line($this->describe($line, $dates));
                $room--;
                $listed++;
            }
        }

        if ($total > $listed) {
            $mail->line(__('leave.recount.summary_more', ['count' => $total - $listed]));
        }

        return $mail->action(__('leave.recount.summary_action'), FrontendUrl::forNotifiable($notifiable, '/leave'));
    }

    /**
     * @param  array<string, mixed>  $line
     */
    private function describe(array $line, ReaderDates $dates): string
    {
        $holidays = implode('; ', array_map(
            fn (array $h): string => HolidayLabel::of($h).', '.$dates->date($h['date']),
            $line['holidays'] ?? [],
        ));
        $params = [
            'employee' => $line['employee'] ?? __('leave.recount.unknown_person'),
            'type' => $line['type'] ?? '',
            'start' => $line['start'] !== null ? $dates->date((string) $line['start']) : '',
            'end' => $line['end'] !== null ? $dates->date((string) $line['end']) : '',
            'holidays' => $holidays,
            'before' => self::number((float) ($line['before'] ?? 0)),
            'after' => self::number((float) ($line['after'] ?? 0)),
        ];

        // Every key written out whole, so the translation-key check can see each one.
        return match ($line['outcome']) {
            'changed' => ($line['cancelled'] ?? false)
                ? __('leave.recount.line_cancelled', $params)
                : __('leave.recount.line_changed', $params),
            'started' => __('leave.recount.line_started', $params),
            default => match ($line['reason'] ?? 'error') {
                'payroll_closed' => __('leave.recount.line_skipped_payroll_closed', $params),
                'employee_missing' => __('leave.recount.line_skipped_employee_missing', $params),
                default => __('leave.recount.line_skipped_error', $params),
            },
        };
    }

    private static function number(float $days): string
    {
        return rtrim(rtrim(number_format($days, 2, '.', ''), '0'), '.');
    }
}
