<?php

declare(strict_types=1);

return [
    'created' => 'Shift created successfully.',
    'updated' => 'Shift updated.',
    'deleted' => 'Shift deleted.',
    'assigned' => 'Shift assigned to :count employees.',
    'default_required' => 'Make another shift the default first. People with no shift of their own are rated against the default.',
    'default_must_be_active' => 'The default shift must be active.',
    'split_requires_both' => 'Set both the end of the first segment and the start of the second, or neither.',
    'split_out_outside' => 'The first segment must end after the shift starts and before it ends.',
    'split_in_outside' => 'The second segment must start after the first ends and before the shift ends.',
    'split_segment_short' => 'Each segment must be at least :minutes minutes long.',
    'split_locked' => 'This shift already has attendance records, so its second segment cannot be set, changed or removed. Create a new shift and assign it instead.',
    'split_bounds_locked' => 'This shift already has attendance records, so the start or end of a split shift cannot be changed. Create a new shift and assign it instead.',
];
