<?php

return [
    /*
    | Firebase Cloud Messaging can be turned off without stopping in-app
    | notifications. FIREBASE_CREDENTIALS is an absolute path, or a path
    | relative to the Laravel base path. The service-account file itself
    | must stay outside the repository and the web public directory.
    */
    'enabled' => env('FIREBASE_ENABLED', false),
    'project_id' => env('FIREBASE_PROJECT_ID'),
    'credentials' => env('FIREBASE_CREDENTIALS'),
];
