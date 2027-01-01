<?php

namespace App\Enums;

/**
 * Whose tasks the board shows, when it is not a named person. Values match the
 * GraphQL enum KanbanPerson.
 */
enum KanbanPerson: string
{
    case ME = 'me';
    case NONE = 'none';
}
