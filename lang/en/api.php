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

    'attributes' => [
        'company_name' => 'company name',
        'expected_students' => 'number of students',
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
