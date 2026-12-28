<?php

namespace App\Core;

/** How far a language is: a draft is for the makers only, a beta may have gaps (they show in English), stable has none. */
enum LocaleStatus: string
{
    case DRAFT = 'draft';
    case BETA = 'beta';
    case STABLE = 'stable';
}
