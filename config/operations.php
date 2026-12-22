<?php

return [
    'backup_keep_days' => (int) env('BACKUP_KEEP_DAYS', 30),
    // rclone destination such as "remote:bucket/folder". Empty turns off-server copies off.
    'offsite_remote' => env('BACKUP_RCLONE_REMOTE'),
    'offsite_keep_days' => (int) env('BACKUP_OFFSITE_KEEP_DAYS', 90),
];
