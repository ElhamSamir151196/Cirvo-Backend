<?php

return [
    // Inboxes that get an email for every Contact page message (comma separated). Empty: stored only.
    'notify' => array_values(array_filter(array_map('trim', explode(',', (string) env('CONTACT_NOTIFY_EMAIL', ''))))),
];
