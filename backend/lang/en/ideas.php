<?php

return [
    'project_unknown' => 'This project does not exist, or you cannot see it.',
    'adopted_locked' => 'This idea is adopted and can no longer be changed. Reopen it to edit it.',
    'conflict' => 'The idea has changed since you opened it (state :at). Reload, or save again to overwrite.',
    'visible_needs_project' => '«Visible to the project» only applies to an idea with a project.',
    'status_proposal' => 'A proposal is adopted or discarded; you do not set its status yourself.',
    'implemented_with_required' => 'Say what the idea was implemented with: a todo or a reference.',
    'todo_unknown' => 'This todo does not exist, or you may not change it.',
    'todo_of_other_idea' => 'This todo already belongs to another idea.',
    'proposal' => [
        'kind_required' => 'Say what the proposal is: a new project (project) or an addition (plan).',
        'kind_without_recipient' => 'Only a proposal to a person has a kind.',
        'recipient_unknown' => 'There is no active person with :email.',
        'recipient_agent' => ':name is an agent. Proposals go to people.',
        'recipient_self' => 'Address a proposal to somebody else.',
        'recipient_right_project' => ':name may not create projects. Choose a person who may.',
        'recipient_right_plan' => ':name may not import plans into the project “:project”.',
        'project_required' => 'An addition needs the project it belongs to.',
        'limit' => 'You already have :limit open proposals. Wait until one is adopted or discarded.',
        'template_new_project' => 'Labels of a template are only for a new project.',
        'template_unused' => 'The draft has labels of its own. The template “:template” is not used.',
        'no_draft' => 'The proposal has no draft. Adjust it in the assistant.',
        'project_gone' => 'The project of this proposal no longer exists.',
        'project_archived' => 'The project “:project” is archived.',
        'recipient_gone' => 'The person the proposal went to no longer exists.',
    ],
];
