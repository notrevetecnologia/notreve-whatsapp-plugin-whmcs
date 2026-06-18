<?php

/**
 * Notreve WhatsApp Plugin for WHMCS — Queue Processor (Standalone CLI)
 *
 * IMPORTANT: This file is OPTIONAL.
 * The queue is processed automatically via the WHMCS built-in cron
 * using the AfterCronJob hook registered in hooks.php.
 * No separate server cron is needed as long as the WHMCS cron is running.
 *
 * Use this file only if you want to run the queue processor independently,
 * for example for manual testing or a dedicated processing schedule.
 *
 * Usage (optional):
 *   php /path/to/whmcs/modules/addons/notreve_whatsapp/cron.php
 */

// Only allow CLI execution
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Access denied. This script must be run from command line.');
}

define('NOTREVE_CRON', true);

// Detect WHMCS root
$dir = __DIR__;
$whmcsRoot = null;
for ($i = 0; $i < 6; $i++) {
    if (file_exists($dir . '/configuration.php') && file_exists($dir . '/init.php')) {
        $whmcsRoot = $dir;
        break;
    }
    $dir = dirname($dir);
}

if (!$whmcsRoot) {
    fwrite(STDERR, '[Notreve WA] Could not locate WHMCS root.' . PHP_EOL);
    exit(1);
}

// Bootstrap WHMCS
define('ROOTDIR', $whmcsRoot);
define('ADMINAREA', true);

require_once $whmcsRoot . '/init.php';

// Autoload internal classes
$addonDir = __DIR__;
spl_autoload_register(function (string $class) use ($addonDir) {
    $prefix = 'NotreveWhatsapp\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = $addonDir . '/includes/' . $relative . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

use NotreveWhatsapp\QueueWorker;
use NotreveWhatsapp\SettingsService;

try {
    if (!SettingsService::isEnabled()) {
        exit(0);
    }

    if (!SettingsService::isQueueEnabled()) {
        exit(0);
    }

    $worker = new QueueWorker();
    $worker->run();
} catch (\Throwable $e) {
    fwrite(STDERR, '[Notreve WA] Fatal error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

exit(0);
