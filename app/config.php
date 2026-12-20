<?php
// Settings. Environment variables (e.g. on Vercel) override these values.
return [
    // Key for every change (default "~~", not case-sensitive). On Vercel, JOM_UPDATE_KEY overrides it.
    'update_key' => getenv('JOM_UPDATE_KEY') ?: '~~',
    // Name shown in the header and browser tab.
    'site_name' => getenv('JOM_SITE_NAME') ?: 'Jom',
    'site_tagline' => getenv('JOM_TAGLINE') ?: 'Rancang trip bersama: siapa pergi, tentatif, barang yang perlu dibawa.',
    // Currency shown in the budget section of new trips.
    'currency' => getenv('JOM_CURRENCY') ?: 'RM',
];
