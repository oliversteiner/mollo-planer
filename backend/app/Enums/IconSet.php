<?php

namespace App\Enums;

/**
 * Which icons the whole installation shows: Font Awesome Free (part of every build) or Font Awesome Pro (files the operator
 * puts on the server). Names and values match the GraphQL enum IconSet.
 */
enum IconSet: string
{
    case FREE = 'free';
    case PRO = 'pro';
}
