<?php

return [
    'pair' => 'Version and release belong together: set both or clear both.',
    'version_format' => 'The version has the form M.m, for example 1.4.',
    'not_done' => 'Not done yet: :tasks. Finish them or move them to another milestone.',
    'commit_missing' => 'Done tasks of a released version need a commit (hash or “none”).',
    'commit_missing_tasks' => 'Without commit: :tasks. Enter a commit or “none”.',
    'and_more' => ':list and :count more',
    'status' => [
        'idea' => 'Idea',
        'planned' => 'Planned',
    ],
    'task_not_done' => 'The task belongs to a released version and must be done.',
    'commit_format' => 'Enter a hash of 7 to 40 characters (digits and letters a to f), or choose “No commit” (none).',
    'none_only_done' => '“No commit” (none) is only for done tasks.',
    'none_with_commits' => '“No commit” (none) cannot stand next to a hash. Remove the hashes or “No commit”.',
    'date_only_released' => 'Only a released version has a release date.',
];
