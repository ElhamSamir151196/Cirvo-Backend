<?php

return [
    'created' => 'Created successfully.',
    'updated' => 'Updated successfully.',
    'deleted' => 'Deleted successfully.',

    'auth' => [
        'registration_received' => 'Request sent. Once a Cirvo admin approves your company, you can sign in and create accounts for your students.',
        'signed_in' => 'Signed in successfully.',
        'signed_out' => 'Signed out.',
        'invalid_credentials' => 'The phone number or password is incorrect.',
        'account_suspended' => 'Your account is suspended. Contact your administrator.',
        'organization_pending' => ':name is still waiting for admin approval. You can sign in as soon as it\'s approved.',
        'organization_rejected' => ':name\'s registration wasn\'t approved. We couldn\'t verify the company. Contact support if you think this is a mistake.',
        'organization_suspended' => ':name is currently suspended. Contact support for help.',
        'reset_code_sent' => 'If this number is registered, we\'ve sent a code to it.',
        'invalid_otp' => 'The code is incorrect or has expired. Request a new code and try again.',
        'password_reset' => 'Password reset. You can now sign in with your new password.',
        'session_revoked' => 'The device was signed out.',
        'sessions_revoked' => 'All other devices were signed out.',
    ],

    'organizations' => [
        'access_denied' => 'You don\'t have access to this organization.',
        'not_pending' => 'Only companies waiting for review can be approved or rejected.',
        'approved' => 'The company was approved.',
        'rejected' => 'The company was rejected.',
    ],

    'members' => [
        'updated' => 'Member updated.',
        'removed' => 'Member removed from the organization.',
        'suspended' => 'Member suspended. They can\'t enter this organization until reactivated.',
        'reactivated' => 'Member reactivated.',
        'sessions_revoked' => 'The member was signed out on all devices.',
        'cannot_manage_self' => 'You can\'t change your own membership. Ask another admin.',
        'cannot_manage_owner' => 'The organization owner can\'t be changed or removed.',
        'invitations_sent' => '{0} No invitations were sent.|{1} 1 invitation sent.|[2,*] :count invitations sent.',
        'invitation_resent' => 'Invitation sent again.',
        'invitation_revoked' => 'Invitation revoked. The link no longer works.',
        'invitation_accepted' => 'Welcome to :name!',
        'invitation_invalid' => 'This invitation link is invalid or has expired. Ask your admin to send a new one.',
        'invitation_not_pending' => 'Only pending invitations can be resent or revoked.',
        'invitation_resend_too_soon' => 'Please wait a minute before sending this invitation again.',
        'already_member' => 'This phone number already belongs to a member of this organization.',
        'skip_reasons' => [
            'already_member' => 'Already a member',
            'duplicate' => 'Repeated in the list',
        ],
    ],

    'teams' => [
        'created' => 'Team created.',
        'updated' => 'Team updated.',
        'deleted' => 'Team deleted. Its members are now without a team.',
    ],

    'settings' => [
        'updated' => 'Preferences saved.',
    ],

    'attributes' => [
        'company_name' => 'company name',
        'expected_students' => 'number of students',
        'phones' => 'phone numbers',
        'phone_line' => 'phone number',
        'role' => 'role',
        'team_id' => 'team',
        'timezone' => 'time zone',
        'attendance.grace_period_minutes' => 'grace period',
        'attendance.heartbeat_interval_seconds' => 'heartbeat interval',
        'attendance.minimum_attendance_percent' => 'minimum attendance',
        'accept_terms' => 'terms and privacy policy',
    ],

    'errors' => [
        'validation' => 'The given data is invalid.',
        'unauthenticated' => 'You need to sign in to continue.',
        'forbidden' => 'You do not have permission to perform this action.',
        'not_found' => 'The requested resource was not found.',
        'method_not_allowed' => 'This method is not allowed for this endpoint.',
        'too_many_requests' => 'Too many requests. Please try again later.',
        'server' => 'Something went wrong. Please try again.',
        'no_organization' => 'No organization is selected for this request.',
    ],
];
