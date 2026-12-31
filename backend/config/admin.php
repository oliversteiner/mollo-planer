<?php

return [
    // Folder of the database backups (the same value deploy/db-backup.sh reads); app:doctor looks at the newest one.
    'backup_dir' => env('DEPLOY_BACKUP_DIR'),
];
