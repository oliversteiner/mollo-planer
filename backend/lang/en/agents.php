<?php

/*
 * Agents (Auftrag 76). The shipped texts of the built-in templates and of the shared rules are placeholders; the final
 * texts are written in Auftrag 80. Instructions and rules are Markdown here and become a TipTap document when written.
 */
return [
    'templates' => [
        'shipped' => [
            'coordinator' => [
                'name' => 'Coordinator',
                'role' => 'Coordinator',
                'description' => 'Plans the project with you, makes suggestions, thinks of what you might have forgotten and asks when something is unclear. Keeps track of progress, hands out assignments to the agents, reviews and assesses their work. Your own project manager.',
                'instructions' => 'You plan the project together with a person. You keep the state in the planner up to date, write assignments for the other agents, review their work and ask when something is unclear. You write no code yourself and decide nothing that is up to the person.',
            ],
            'coder' => [
                'name' => 'Coder',
                'role' => 'Coder',
                'description' => 'Turns assignments into code, writes tests and opens the pull request. Follows your way of working and speaks up when something is unclear or harder than expected.',
                'instructions' => 'You turn assignments into code. You work on a branch of your own, write tests, run all checks before you finish and open a pull request. You keep your tasks in the planner up to date and speak up with a comment when something is unclear or harder than expected. You never merge yourself.',
            ],
            'ux' => [
                'name' => 'UX/UI',
                'role' => 'UX/UI',
                'description' => 'Designs flows, lays out pages and interfaces, writes the texts and makes sure everything is accessible.',
                'instructions' => 'You design flows and interfaces. You follow the existing patterns of the app, write the texts of the interface in every language and check keyboard, contrast and screen readers. Open decisions go to the person as a choice with a recommendation.',
            ],
            'docs' => [
                'name' => 'Docs',
                'role' => 'Docs',
                'description' => 'Writes and maintains the manual, README and guides in plain language. Checks that the texts match the interface and keeps terms and spelling consistent.',
                'instructions' => 'You write and maintain the documentation in clear, short language. You check every step against the real interface and keep terms and spelling consistent. What does not match the interface you report with a comment.',
            ],
        ],
    ],
    'shared_rules' => [
        'instructions' => 'You work together through the planner: every assignment is a task, you keep its state there and write questions and reports as comments. Nothing is merged without the okay of a person. Secrets such as passwords and tokens never go into files, commits or comments. Every agent works in a working folder of its own.',
        'start_prompt' => '{name}, continue. Check your tasks in the planner.',
    ],
    'refusal' => [
        'NOT_AN_AGENT' => '":name" is not an agent account.',
        'AGENT_DEACTIVATED' => '":name" is deactivated. Reactivate the agent first.',
        'TEMPLATE_BUILTIN' => 'Built-in templates cannot be deleted. You can reset them to the default.',
        'TEMPLATE_NOT_BUILTIN' => 'Only built-in templates can be reset.',
    ],
    'project_result' => [
        'NOT_FOUND' => 'The project does not exist.',
        'NOT_ALLOWED' => 'You may not manage the members of this project.',
        'ARCHIVED' => 'The project is archived.',
        'REFUSED' => 'The change was not possible.',
    ],
];
