<?php

namespace App\Core\Admin;

/** The result of one check of app:doctor. The number is the exit code it asks for. */
enum CheckStatus: int
{
    case Ok = 0;
    case Warning = 1;
    case Error = 2;
}
