<?php

namespace App\Enums;

/**
 * What adopting a proposal makes (Auftrag 83): a new project, or an addition to the idea's project. A private idea
 * has no kind.
 */
enum IdeaKind: string
{
    case PROJECT = 'project';
    case PLAN = 'plan';
}
