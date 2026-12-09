<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],
    'booth' => [
        'key' => env('BOOTH_API_KEY', 'test'),
        // Sheets a coupon prints at least, per product id: BigRoom 4 / 6 Photos = 2.
        'default_prints' => [11 => 2, 12 => 2],
    ],
    // Public frame catalog (/frames): the booths' public Drive frames folder, read with an
    // API key restricted to the Drive API. Pictures are shown from Google, not stored here.
    'frames' => [
        'folder_id' => env('FRAMES_DRIVE_FOLDER_ID', ''),
        'api_key' => env('FRAMES_DRIVE_API_KEY', ''),
        'new_days' => (int) env('FRAMES_NEW_DAYS', 14),
        'cache_minutes' => (int) env('FRAMES_CACHE_MINUTES', 10),
    ],
    // Soft file page (/s/{code}) the booth's QR opens: photos are read from the session's
    // public Drive folder (same API key as the frame catalog unless set apart).
    'softfile' => [
        'days' => (int) env('SOFTFILE_DAYS', 3),               // free storage after the session
        'hold_days' => (int) env('SOFTFILE_HOLD_DAYS', 90),    // a member keeps it this long
        'api_key' => env('SOFTFILE_DRIVE_API_KEY', env('FRAMES_DRIVE_API_KEY', '')),
        'cache_seconds' => (int) env('SOFTFILE_CACHE_SECONDS', 60),
    ],
    'bca' => [
        'client_id' => env('BCA_SNAP_CLIENT_ID', ''),
        'client_secret' => env('BCA_SNAP_CLIENT_SECRET', ''),
        'public_key' => env('BCA_SNAP_PUBLIC_KEY', ''),
        'partner_id' => env('BCA_SNAP_PARTNER_ID', ''),      // X-PARTNER-ID BCA sends (Group Code)
        'channel_id' => env('BCA_SNAP_CHANNEL_ID', '95251'),  // CHANNEL-ID BCA sends
        'token_ttl' => (int) env('BCA_SNAP_TOKEN_TTL', 900),
        'timestamp_tolerance' => 600,
    ],
    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google_sheets' => [
        'spreadsheet_id' => env('GOOGLE_SHEETS_SPREADSHEET_ID'),
        'range' => env('GOOGLE_SHEETS_RANGE', 'Transactions!A:J'),
        'credentials' => env('GOOGLE_SHEETS_CREDENTIALS'),
        'ca_bundle' => env('GOOGLE_SHEETS_CA_BUNDLE', true),
    ],

];
