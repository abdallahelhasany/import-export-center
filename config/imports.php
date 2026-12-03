<?php

return [
    // Disk and folder used for uploaded source files. Files are stored under random names.
    'disk' => env('IMPORTS_DISK', 'local'),
    'directory' => 'imports',

    // Largest accepted upload, in kilobytes.
    'max_upload_kb' => (int) env('IMPORTS_MAX_UPLOAD_KB', 10240),

    // Rows handled per queued job. One job is one database transaction.
    'batch_sizes' => [25, 100, 250, 500],
    'default_batch_size' => (int) env('IMPORTS_BATCH_SIZE', 100),

    // A queued or running import that has not moved for this long counts as stalled and can be resumed.
    'stall_after_seconds' => (int) env('IMPORTS_STALL_AFTER', 120),

    // Rows shown on the mapping screen.
    'preview_rows' => 5,
];
