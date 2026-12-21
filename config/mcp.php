<?php

return [

    // Where a client may send the user back after sign-in: the Claude apps and Claude Code (local).
    'redirect_domains' => [
        'https://claude.ai',
        'http://localhost',
    ],

    'custom_schemes' => [],

    'authorization_server' => null,

];
