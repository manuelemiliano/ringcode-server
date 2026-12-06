<?php

return [
    'disk' => env('DATABASE_BACKUP_DISK', 's3'),
    'prefix' => env('DATABASE_BACKUP_PREFIX', 'database-backups'),
    'process_timeout' => (int) env('BACKUP_PROCESS_TIMEOUT', 3600),
    'mysql_dump_binary' => env('BACKUP_MYSQL_DUMP_BINARY', 'mysqldump'),
    'mysql_binary' => env('BACKUP_MYSQL_BINARY', 'mysql'),
    'mongodb_dump_binary' => env('BACKUP_MONGODB_DUMP_BINARY', 'mongodump'),
    'mongodb_restore_binary' => env('BACKUP_MONGODB_RESTORE_BINARY', 'mongorestore'),
    'queue_connection' => env('DATABASE_BACKUP_QUEUE_CONNECTION', 'redis'),
    'queue' => env('DATABASE_BACKUP_QUEUE', 'default'),
];
