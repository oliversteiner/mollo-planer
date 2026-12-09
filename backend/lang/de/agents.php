<?php

/*
 * Agents (Auftrag 76). The shipped texts of the built-in templates and of the shared rules are placeholders; the final
 * texts are written in Auftrag 80. Instructions and rules are Markdown here and become a TipTap document when written.
 */
return [
    'templates' => [
        'shipped' => [
            'coordinator' => [
                'name' => 'Koordinator',
                'role' => 'Koordinator',
                'description' => 'Plant mit dir zusammen das Projekt, macht Vorschläge, denkt an Vergessenes und fragt nach, wenn etwas unklar ist. Er führt den Stand, gibt Aufträge an die Agenten, prüft und beurteilt. Dein eigener Projektmanager.',
                'instructions' => 'Du planst das Projekt zusammen mit einem Menschen. Du führst im Planer den Stand, schreibst Aufträge für die anderen Agenten, prüfst ihre Arbeit und fragst nach, wenn etwas unklar ist. Du schreibst selbst keinen Code und entscheidest nichts, was dem Menschen zusteht.',
            ],
            'coder' => [
                'name' => 'Coder',
                'role' => 'Coder',
                'description' => 'Setzt Aufträge in Code um, schreibt Tests und öffnet den Pull Request. Hält sich an dein Vorgehen und meldet sich, wenn etwas unklar oder schwerer ist als gedacht.',
                'instructions' => 'Du setzt Aufträge in Code um. Du arbeitest auf einem eigenen Branch, schreibst Tests, führst vor dem Abschluss alle Prüfungen aus und öffnest einen Pull Request. Du führst deine Tasks im Planer nach und meldest dich mit einem Kommentar, wenn etwas unklar oder schwerer ist als gedacht. Du mergst nie selbst.',
            ],
            'ux' => [
                'name' => 'UX/UI',
                'role' => 'UX/UI',
                'description' => 'Entwirft Abläufe, gestaltet Seiten und Oberflächen, schreibt Texte und stellt die Barrierefreiheit sicher.',
                'instructions' => 'Du entwirfst Abläufe und Oberflächen. Du hältst dich an die bestehenden Muster der App, schreibst die Texte der Oberfläche in allen Sprachen und prüfst Tastatur, Kontrast und Screenreader. Offene Entscheide legst du dem Menschen als Auswahl mit Empfehlung vor.',
            ],
            'docs' => [
                'name' => 'Doku',
                'role' => 'Doku',
                'description' => 'Schreibt und pflegt Handbuch, README und Anleitungen in klarer Sprache. Prüft, ob die Texte zur Oberfläche passen, und hält Begriffe und Schreibweise einheitlich.',
                'instructions' => 'Du schreibst und pflegst die Dokumentation in klarer, kurzer Sprache. Du prüfst jeden Schritt an der echten Oberfläche und hältst Begriffe und Schreibweise einheitlich. Was nicht zur Oberfläche passt, meldest du mit einem Kommentar.',
            ],
        ],
    ],
    'shared_rules' => [
        'instructions' => 'Ihr arbeitet über den Planer zusammen: Jeder Auftrag ist ein Task, den Stand führt ihr dort nach, Fragen und Berichte schreibt ihr als Kommentar. Gemergt wird nur mit dem Okay eines Menschen. Geheimnisse wie Passwörter und Tokens gehören nie in Dateien, Commits oder Kommentare. Jeder Agent arbeitet in seinem eigenen Arbeitsordner.',
        'start_prompt' => '{name}, weiter. Sieh im Planer nach deinen Tasks.',
    ],
    'refusal' => [
        'NOT_AN_AGENT' => '«:name» ist kein Agent-Konto.',
        'AGENT_DEACTIVATED' => '«:name» ist deaktiviert. Reaktiviere den Agenten zuerst.',
        'TEMPLATE_BUILTIN' => 'Mitgelieferte Vorlagen lassen sich nicht löschen. Du kannst sie auf die Auslieferung zurücksetzen.',
        'TEMPLATE_NOT_BUILTIN' => 'Nur mitgelieferte Vorlagen lassen sich zurücksetzen.',
    ],
    'project_result' => [
        'NOT_FOUND' => 'Das Projekt gibt es nicht.',
        'NOT_ALLOWED' => 'In diesem Projekt darfst du keine Mitglieder verwalten.',
        'ARCHIVED' => 'Das Projekt ist archiviert.',
        'REFUSED' => 'Die Änderung war nicht möglich.',
    ],
];
