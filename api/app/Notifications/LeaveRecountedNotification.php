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
 * Tells an employee that their leave was counted again because a run added
 * holidays inside it, and what that did to their balance (LVR-DAYS-10).
 *
 * Not LeaveChangedNotification: that one says HR changed the leave, and nobody
 * did. It holds plain values rather than the request, so a worker with no
 * tenant resolved can render it. A run can notify a whole organisation, so the
 * email is bulk mail (MailBudget); the in-app notice always lands. Filed under
 * the existing `leave_changed` preference.
 */
class LeaveRecountedNotification extends Notification implements BulkMail, ShouldQueue
{
    use Queueable, RespectsNotificationPreferences;

    /**
     * @param  list<array{name: string, name_am?: string|null, date: string}>  $holidays
     */
    public function __construct(
        private readonly string $publicId,
        private readonly string $leaveType,
        private readonly string $start,
        private readonly string $end,
        private readonly float $before,
        private readonly float $after,
        private readonly bool $cancelled,
        private readonly array $holidays,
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
            'leave_request_id' => $this->publicId,
            'leave_type' => $this->leaveType,
            'start_date' => $this->start,
            'end_date' => $this->end,
            'days_before' => $this->before,
            'days_after' => $this->after,
            ...NotificationMessage::make(
                $this->cancelled ? 'notification.inapp.leave_recounted_cancelled' : 'notification.inapp.leave_recounted',
                ['start' => $this->start, 'days' => self::number($this->after), 'given' => self::number($this->before - $this->after)],
                dates: ['start' => 'date'],
                reader: ReaderDates::for($notifiable),
            ),
            'url' => '/leave',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $dates = ReaderDates::for($notifiable);
        $holidays = implode('; ', array_map(fn (array $h): string => HolidayLabel::of($h).', '.$dates->date($h['date']), $this->holidays));

        return (new MailMessage)
            ->subject(__($this->cancelled ? 'leave.recount.subject_cancelled' : 'leave.recount.subject'))
            ->line(__($this->cancelled ? 'leave.recount.body_cancelled' : 'leave.recount.body', [
                'type' => $this->leaveType,
                'start' => $dates->date($this->start),
                'end' => $dates->date($this->end),
                'holidays' => $holidays,
                'before' => self::number($this->before),
                'after' => self::number($this->after),
                'given' => self::number($this->before - $this->after),
            ]))
            ->action(__('leave.recount.action'), FrontendUrl::forNotifiable($notifiable, '/leave'));
    }

    private static function number(float $days): string
    {
        return rtrim(rtrim(number_format($days, 2, '.', ''), '0'), '.');
    }
}
