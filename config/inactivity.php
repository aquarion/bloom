<?php

return [
    // The privacy policy states both of these periods. If you change them here or
    // through the environment, update resources/docs/privacy.md to match, and add
    // an entry to resources/docs/legal-changes.md.
    'warning_after_days' => env('INACTIVITY_WARNING_DAYS', 83),
    'tombstone_after_days' => env('INACTIVITY_TOMBSTONE_DAYS', 90),
];
