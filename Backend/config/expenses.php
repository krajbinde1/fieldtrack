<?php

return [
    'reminder_cooldown_minutes' => (int) env('EXPENSE_REMINDER_COOLDOWN_MINUTES', 30),
    'attachments' => [
        'max_count' => (int) env('EXPENSE_ATTACHMENT_MAX_COUNT', 10),
        'max_kilobytes' => (int) env('EXPENSE_ATTACHMENT_MAX_KB', 10240),
        'mimes' => [
            'image/jpeg',
            'image/png',
            'image/webp',
            'application/pdf',
        ],
    ],
];
