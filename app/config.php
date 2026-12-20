<?php
// Settings. Environment variables (e.g. on Vercel) override these values.
return [
    // Name shown in the header and browser tab.
    'site_name' => getenv('JOM_SITE_NAME') ?: 'Jom',
    'site_tagline' => getenv('JOM_TAGLINE') ?: 'Rancang trip bersama: siapa pergi, tentatif, barang yang perlu dibawa.',
    // Sign-up: '' = anyone can create an account.
    // Set a code (JOM_SIGNUP_CODE) to allow only people who know it.
    'signup_code' => getenv('JOM_SIGNUP_CODE') ?: '',
    // Currency shown in the budget section of new trips.
    'currency' => getenv('JOM_CURRENCY') ?: 'RM',
];
