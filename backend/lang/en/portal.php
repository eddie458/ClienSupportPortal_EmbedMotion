<?php

return [
    'invalid_login' => 'The username or password is incorrect.',
    'password_bytes' => 'The password must fit in 72 bytes. Some characters take up more than one byte.',
    'invalid_link' => 'This link is no longer valid. Request a new one.',
    'upload_type' => 'The file contents must match an allowed extension.',
    'upload_required' => 'Select at least one file.',
    'archived' => 'The project is archived.',
    'related_ticket' => 'Select another ticket in the same project.',
    'invalid_assignee' => 'Select an active developer on this project.',
    'invalid_classification' => 'This value does not belong to this project.',
    'invalid_member' => 'This account is unavailable for the project.',
    'shared_project' => 'Shared accounts must be assigned to exactly one project.',
    'admin_disable' => 'You cannot deactivate your own account or remove your administrator role.',
    'pending' => 'The user must accept their invitation.',
    'http' => ['401' => 'Sign in to continue.', '403' => 'You don’t have permission to do this.', '404' => 'We couldn’t find this resource.', '413' => 'The submission exceeds the server limit.', '419' => 'The form session expired. Please try again.', '422' => 'Check the information in the form.', '429' => 'Too many attempts. Try again in a few minutes.'],
    'events' => ['created' => 'Request received', 'public_reply' => 'New reply', 'internal_note' => 'New internal note', 'status' => 'Status updated', 'assignment' => 'Ticket assigned', 'awaiting_client' => 'We need more information', 'resolved' => 'Request resolved', 'reopened' => 'Request reopened', 'closed' => 'Request closed', 'invited' => 'Activate your support account', 'reset_password' => 'Reset your password'],
    'mail' => ['greeting' => 'Hello, :name,', 'open' => 'Open the link to continue.'],
];
