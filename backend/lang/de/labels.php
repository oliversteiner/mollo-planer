<?php

return [
    'templates' => [
        'software-development' => ['name' => 'Softwareentwicklung', 'description' => 'Vorlage für Software- und Produktentwicklung: von der Recherche bis zur ersten Freigabe.'],
        'event' => ['name' => 'Event', 'description' => 'Vorlage für Veranstaltungen und Konferenzen: Planung, Referenten und Ankündigung.'],
        'podcast' => ['name' => 'Podcast', 'description' => 'Vorlage für eine Podcast-Produktion: von der Themenidee bis zur Veröffentlichung.'],
    ],
    'categories' => [
        'phase' => 'Phase',
        'type' => 'Typ',
        'status' => 'Status',
        'trade' => 'Gewerk',
        'pipeline' => 'Pipeline',
        'promotion' => 'Promotion',
    ],
    'copy_of' => 'Kopie von :name',
    'not_in_set' => 'Dieses Label gehört nicht zu den Labels des Projekts.',
    'too_many' => 'Höchstens :max Labels.',
    'at_least_one' => 'Eine Vorlage braucht mindestens ein Label.',
    'duplicate_name' => 'Jeder Name darf in einer Sprache nur einmal vorkommen.',
    'key_invalid' => 'Dieser Schlüssel ist ungültig: erlaubt sind a–z, 0–9, _ und -, höchstens 40 Zeichen.',
    'key_twice' => 'Dieses Label steht doppelt in der Liste.',
    'name_invalid' => 'Ein Name hat 1 bis 40 Zeichen, in Deutsch oder Englisch.',
    'language_twice' => 'Jede Sprache darf bei einem Label nur einmal vorkommen.',
    'key_missing' => 'Ein Label braucht einen Schlüssel oder einen Namen, aus dem er entsteht.',
    'template_name_taken' => 'Eine Vorlage mit diesem Namen gibt es schon.',
    'template_unknown' => 'Diese Vorlage gibt es nicht.',
    'template_invalid' => 'Die Vorlage ist an dieser Stelle nicht gültig (:path): :problem',
];
