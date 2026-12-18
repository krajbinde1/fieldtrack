<?php

return [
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
