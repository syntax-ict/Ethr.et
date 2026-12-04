<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\Announcement;
use App\Notifications\Concerns\RespectsNotificationPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class AnnouncementNotification extends Notification
{
    use Queueable, RespectsNotificationPreferences;

    public function __construct(
        private readonly Announcement $announcement,
    ) {}

    protected function preferenceType(): NotificationType
    {
        return NotificationType::ANNOUNCEMENT;
    }

    public function via(object $notifiable): array
    {
        return $this->filterChannels($notifiable, ['database']);
    }

    public function toArray(object $notifiable): array
    {
        return [
            'announcement_id' => $this->announcement->public_id,
            'title' => $this->announcement->title,
            'priority' => $this->announcement->priority,
            'message' => $this->announcement->requires_acknowledgement
                ? __('announcements.needs_acknowledgement', ['title' => $this->announcement->title])
                : $this->announcement->title,
            'requires_acknowledgement' => (bool) $this->announcement->requires_acknowledgement,
            'url' => '/announcements?read='.$this->announcement->public_id,
        ];
    }
}
