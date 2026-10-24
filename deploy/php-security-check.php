<?php
declare(strict_types=1);

// This project deploys upstream PHP 8.4 Docker images, not distro backports.
// Review this guard alongside Dockerfile.v1 before changing PHP release families.
if (PHP_MAJOR_VERSION !== 8 || PHP_MINOR_VERSION !== 4 || version_compare(PHP_VERSION, '8.4.27', '<')) {
    fwrite(STDERR, 'STOP: PHP '.PHP_VERSION.' does not meet the HRM PHP2Shell baseline (PHP 8.4.27+ within 8.4).'.PHP_EOL);
    exit(1);
}

echo 'PHP2Shell version check passed: PHP '.PHP_VERSION.' ('.PHP_SAPI.').'.PHP_EOL;
