<?php
/* =====================================================================
 *  CloudBites configuration
 *
 *  This file lives on EFS together with the rest of the app, so ONE edit
 *  here changes EVERY web server behind the load balancer instantly.
 *  (Classroom demo: change APP_TAGLINE, then refresh through the ALB.)
 * ===================================================================== */

define('APP_NAME',     'CloudBites');
define('APP_TAGLINE',  'Hot food, served from the cloud');

// Branding: "CloudBites by Aviz Academy". Logo files are in assets/.
define('BRAND_NAME', 'Aviz Academy');
define('BRAND_URL',  '');   // e.g. 'https://your-website' to make the Aviz Academy logo a link
define('APP_VERSION',  'v1.0');
define('APP_TIMEZONE', 'Asia/Kolkata');

define('CURRENCY',            '₹');
define('DELIVERY_FEE',        30);   // charged when the bill is below FREE_DELIVERY_ABOVE
define('FREE_DELIVERY_ABOVE', 499);
define('ORDER_PREFIX',        'CB');
define('MAX_ORDERS',          500);  // oldest orders are trimmed beyond this

// Kitchen dashboard PIN. Leave '' for open access (fine for a classroom lab).
// Set something like '4321' to protect the kitchen, menu changes and the stress switch.
define('ADMIN_PIN', '');

// Longest CPU stress run allowed from the "Behind the scenes" page.
define('MAX_STRESS_MINUTES', 15);

// Paths: data and uploads sit on EFS next to the code.
define('APP_ROOT',   dirname(__DIR__));
define('DATA_DIR',   APP_ROOT . '/data');
define('UPLOAD_DIR', APP_ROOT . '/uploads');

// An instance that hasn't checked in for this many seconds is shown as offline.
define('NODE_TIMEOUT', 45);
// How often (seconds) each instance writes its heartbeat file to EFS.
define('HEARTBEAT_SECONDS', 2);
