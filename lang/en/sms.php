<?php

// SMS texts. Keep them short: Arabic SMS segments are 70 characters, Latin 160.
return [
    'password_reset_code' => 'Your Cirvo code is :code. It expires in :minutes minutes. Never share it.',
    'password_changed' => 'Your Cirvo password was just changed. If this wasn\'t you, contact your administrator.',
    'organization_approved' => ':name is approved on Cirvo. You can sign in now.',
    'organization_rejected' => ':name\'s registration on Cirvo wasn\'t approved. Contact support for details.',
    'organization_suspended' => ':name is suspended on Cirvo. Contact support for details.',
    'organization_reactivated' => ':name is active again on Cirvo. You can sign in now.',
    'invitation' => ':inviter invited you to join :organization on Cirvo as :role. Accept: :url',
    'passwordless_link' => 'Your one-time sign-in link for :organization (valid :minutes min): :url',
    'roles' => ['admin' => 'an admin', 'mentor' => 'a mentor', 'student' => 'a student'],
];
