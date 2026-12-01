<?php

declare(strict_types=1);

return [
    // The leave, payslip, missing-punch and trial e-mails take their subject and
    // body from App\Support\NotificationTemplates, which tenants can edit.

    // Payroll notifications
    'view_payslip' => 'View Payslip',
    'view_attendance' => 'View Attendance',
    'upgrade_plan' => 'Upgrade Plan',

    // Attendance corrections

    // Profile update requests
    'profile_update_requested_body' => ':name has requested a change to protected profile fields.',
    'profile_update_approved_body' => 'Your requested change to :field has been approved.',
    'profile_update_rejected_body' => 'Your requested change to :field has been rejected.',

    // Approval reminders
    'approval_reminder_subject' => 'Approvals Waiting on You',
    'approval_escalated_subject' => 'An approval is overdue',
    'approval_escalated_hint' => 'Please follow up with them, or ask HR to decide it if they are away.',
    'approval_escalated_action' => 'Open approvals',

    // Approval routing
    'review_request' => 'Review Request',
    'device_offline_subject' => 'A biometric device has gone offline',
    'device_silent_adms_subject' => 'A biometric device is not connected: :name',
    'device_silent_push_subject' => 'No punches from a biometric device today: :name',
    'device_sync_failed_subject' => 'Biometric device sync failed: :name',
    'device_sync_failed_body' => 'Sync for device ":name" failed after every retry and no attendance events are being collected from it. The device reported: :reason',
    'device_action' => 'View device status',

    // Billing
    // In-app notifications, rendered in the recipient's language when sent
    // (User::preferredLocale). Each carries a `url` the notification opens.
    'inapp' => [
        'attendance_high_risk' => ':name punched with a risk score of :score. Review it before payroll.',
        'approval_reminder' => 'You have :count approvals waiting. The oldest has waited :hours hours.',
        'approval_escalated' => ':name\'s :type has waited :hours hours for :approver to decide it.',
        'attendance_anomaly' => 'Attendance anomaly for :name: :type',
        'correction_approved' => 'Your attendance correction for :date was approved.',
        'correction_rejected' => 'Your attendance correction for :date was rejected.',
        'correction_requested' => ':name asked for an attendance correction.',
        'overtime_requested' => ':name asked to work :hours hours of overtime on :date.',
        'overtime_approved' => 'Your overtime for :date was approved.',
        'overtime_rejected' => 'Your overtime for :date was not approved.',
        'phone_requested' => ':name registered a phone away from work. It punches once you approve it.',
        'phone_replacement_requested' => ':name asked to replace their attendance phone.',
        'phone_approved' => 'Your attendance phone was approved. Punch with it from now on.',
        'phone_rejected' => 'Your attendance phone was not approved.',
        'phone_rejected_reason' => 'Your attendance phone was not approved: :reason',
        'phone_revoked' => 'Your attendance phone was revoked. Register the phone you use now.',
        'phone_revoked_reason' => 'Your attendance phone was revoked: :reason. Register the phone you use now.',
        'device_offline' => 'Device ":name" has gone offline.',
        'device_silent_adms' => 'Device ":name" is not connected.',
        'device_silent_push' => 'No punches from device ":name" today.',
        'title_access_held' => ':count account is waiting for the role its position gives.|:count accounts are waiting for the role their positions give.',
        'leave_approved' => 'Your leave request was approved.',
        'leave_changed' => 'Your approved leave was changed by HR.',
        'leave_recount_summary' => 'Leave counted again after new holidays. Requests changed: :changed. Days given back: :days. Left for you to check: :other.',
        'leave_recounted' => 'Your leave starting :start now counts :days days. :given days went back to your balance because of new holidays.',
        'leave_recounted_cancelled' => 'Your leave starting :start was cancelled because every day in it is now a holiday. :given days went back to your balance.',
        'leave_rejected' => 'Your leave request was rejected.',
        'leave_requested' => ':name asked for leave.',
        'missing_check_in' => ':name did not check in on :date.',
        'missing_check_out' => ':name did not check out on :date.',
        'payroll_processed' => 'Payroll for :period has been calculated.',
        'payslip_available' => 'Your payslip for :period is ready.',
        'trial_expiring' => 'Your trial ends in :days day. Choose a plan to keep using ETHR.|Your trial ends in :days days. Choose a plan to keep using ETHR.',
    ],
    'push_unavailable' => 'Phone notifications are not set up on this server yet.',
    'approval_reminder_line' => 'You have :count approval requests waiting for you.',
    'approval_reminder_oldest' => 'The oldest has been waiting :hours hours.',
    'approval_reminder_action' => 'Review approvals',
    'device_offline_line' => 'The device ":name" at :location has gone offline.',
    'device_offline_action' => 'View device status',
    'device_silent_adms_line' => 'The device ":name" at :location has not connected to ETHR for a while during working hours.',
    'device_silent_push_line' => 'The device ":name" at :location has sent no punches today, though people there have badge numbers.',
    'device_silent_hint' => 'If the office is closed today, nothing needs doing. Otherwise check that the terminal is switched on and can reach the internet.',
    'device_silent_action' => 'View device',
    'title_access_held_subject' => ':count account is waiting for the role its position gives|:count accounts are waiting for the role their positions give',
    'title_access_held_line' => ':count account follows its position, but its role is not the one the position gives yet.|:count accounts follow their positions, but their roles are not the ones the positions give yet.',
    'title_access_held_hint' => 'Open Users and access, check the role each title gives, and press Apply on the ones you agree with.',
    'title_access_held_action' => 'See the accounts',
    'unknown_location' => 'an unnamed location',
];
