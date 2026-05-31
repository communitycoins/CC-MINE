<?php
require_once __DIR__ . '/stratum.php';
require_once __DIR__ . '/conf.php';

define('ROOT', $config['root']);

startupChecks();

while (true) {
    handleSocketRequests(microtime(true) + 1);
}
?>