<?php

use App\Support\BuildInfo;

/*
 * Which state of the app runs (Auftrag 96 C): version, build number of the deploy run, commit. Read once (config:cache
 * keeps it; every deploy rebuilds that cache). See App\Support\BuildInfo.
 */
return BuildInfo::read(
    storage_path('app/build.json'),
    base_path('../frontend/app/data/versions.json'),
    base_path('../.git'),
);
