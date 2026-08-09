<?php
/* [CC-MINE-worker-claim-010]
Small backend for CC-MINE dashboard Interact claims.
RC2m: allows 5k message-to-the-world text; monitor still publishes all worker state.
RC2k: verifies with Core and queues signed claims in monitor/interact-inbox; workers/ is written only by the monitor.
*/

header('Content-Type: application/json; charset=utf-8');

function respond($ok, $data = [], $status = 200) {
    http_response_code($status);
    echo json_encode(array_merge(['ok' => $ok ? true : false], $data), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    exit;
}

function fail($error, $status = 400) {
    respond(false, ['error' => $error], $status);
}

function findConfigPath() {
    $monitorDir = @realpath(__DIR__ . DIRECTORY_SEPARATOR . 'monitor');
    if ($monitorDir === false || $monitorDir === '') {
        return null;
    }

    $path = dirname($monitorDir) . DIRECTORY_SEPARATOR . 'conf.php';
    if (is_file($path) && is_readable($path)) {
        return $path;
    }

    return null;
}


function valueOr($array, $key, $default) {
    return is_array($array) && array_key_exists($key, $array) ? $array[$key] : $default;
}


function applyCoinRuntimeConfig(&$config) {
    $coinKey = '';
    if (isset($config['meta']) && is_array($config['meta']) && !empty($config['meta']['coin'])) {
        $coinKey = (string)$config['meta']['coin'];
    }
    if ($coinKey === '' || empty($config['coins']) || !is_array($config['coins']) || empty($config['coins'][$coinKey]) || !is_array($config['coins'][$coinKey])) {
        return;
    }
    $coinConfig = $config['coins'][$coinKey];
    if (!isset($config['daemon']) || !is_array($config['daemon'])) {
        $config['daemon'] = [];
    }
    if (!empty($coinConfig['daemon']) && is_array($coinConfig['daemon'])) {
        foreach (['host', 'port', 'user', 'pass'] as $key) {
            if (array_key_exists($key, $coinConfig['daemon'])) {
                $config['daemon'][$key] = $coinConfig['daemon'][$key];
            }
        }
    }
    $daemonMap = [
        'rpcHost' => 'host',
        'rpcPort' => 'port',
        'rpcUser' => 'user',
        'rpcPassword' => 'pass',
        'rpcPass' => 'pass',
    ];
    foreach ($daemonMap as $source => $target) {
        if (array_key_exists($source, $coinConfig)) {
            $config['daemon'][$target] = $coinConfig[$source];
        }
    }
}

function coinKeyFromConfig($config) {
    $coin = '';
    if (isset($config['meta']) && is_array($config['meta']) && !empty($config['meta']['coin'])) {
        $coin = (string)$config['meta']['coin'];
    }
    $coin = strtolower(preg_replace('/[^A-Za-z0-9_-]+/', '_', $coin));
    return $coin !== '' ? $coin : 'default';
}

function workerProfilesRoot($config, $configPath) {
    if (isset($config['workerProfiles']) && is_array($config['workerProfiles']) && !empty($config['workerProfiles']['dir'])) {
        return rtrim((string)$config['workerProfiles']['dir'], DIRECTORY_SEPARATOR);
    }
    if ($configPath !== null) {
        return dirname($configPath) . DIRECTORY_SEPARATOR . 'workers';
    }
    return __DIR__ . DIRECTORY_SEPARATOR . 'workers';
}

function normalizeText($value) {
    $value = (string)$value;
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    return $value;
}

function utf8Length($value) {
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }
    return strlen($value);
}

function canonicalClaimText($coin, $worker, $action, $value) {
    return "CC-MINE miner claim\n" .
        "coin=" . $coin . "\n" .
        "worker=" . $worker . "\n" .
        "action=" . $action . "\n" .
        "value=" . normalizeText($value);
}

function readJsonInput() {
    $raw = @file_get_contents('php://input');
    $json = ($raw !== false && trim($raw) !== '') ? json_decode($raw, true) : null;
    if (is_array($json)) {
        return $json;
    }
    return $_POST;
}

function loadProfileByWorker($dir, $worker) {
    if (!is_dir($dir)) {
        return null;
    }
    $files = glob(rtrim($dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '*.json');
    if (!is_array($files)) {
        return null;
    }
    foreach ($files as $path) {
        $raw = @file_get_contents($path);
        $json = ($raw !== false) ? json_decode($raw, true) : null;
        if (!is_array($json) || empty($json['worker'])) {
            continue;
        }
        if ((string)$json['worker'] === (string)$worker) {
            return ['path' => $path, 'key' => basename($path, '.json'), 'data' => $json];
        }
    }
    return null;
}

function interactInboxDir() {
    $monitorDir = @realpath(__DIR__ . DIRECTORY_SEPARATOR . 'monitor');
    if ($monitorDir === false || $monitorDir === '') {
        return null;
    }
    return rtrim($monitorDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'interact-inbox';
}

function enqueueInteractClaim($claim) {
    $dir = interactInboxDir();
    if ($dir === null) {
        return [false, 'interact-inbox not found'];
    }
    if (!is_dir($dir)) {
        @mkdir($dir, 01733, true);
    }
    if (is_dir($dir)) {
        @chmod($dir, 01733);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        return [false, 'interact-inbox not writable'];
    }

    if (function_exists('random_bytes')) {
        $random = bin2hex(random_bytes(8));
    } else {
        $random = dechex(mt_rand()) . dechex(mt_rand());
    }
    $name = 'claim-' . time() . '-' . getmypid() . '-' . $random;
    $tmp = $dir . DIRECTORY_SEPARATOR . $name . '.tmp';
    $final = $dir . DIRECTORY_SEPARATOR . $name . '.json';

    $json = json_encode($claim, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return [false, 'claim json encode failed'];
    }
    if (@file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
        @unlink($tmp);
        return [false, 'claim write failed'];
    }
    @chmod($tmp, 0644);
    if (!@rename($tmp, $final)) {
        @unlink($tmp);
        return [false, 'claim publish failed'];
    }
    return [true, basename($final)];
}

function writeJsonFile($path, $data) {
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        return false;
    }
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return false;
    }
    $tmp = $path . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
    if (@file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
        @unlink($tmp);
        return false;
    }
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

function writeTextFile($path, $text) {
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        return false;
    }
    $tmp = $path . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
    if (@file_put_contents($tmp, $text . "\n", LOCK_EX) === false) {
        @unlink($tmp);
        return false;
    }
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

function daemonRpc($config, $method, $params) {
    if (empty($config['daemon']) || !is_array($config['daemon'])) {
        return ['ok' => false, 'error' => 'daemon config missing'];
    }
    foreach (['host', 'port', 'user', 'pass'] as $key) {
        if (!isset($config['daemon'][$key]) || $config['daemon'][$key] === '') {
            return ['ok' => false, 'error' => 'daemon config incomplete'];
        }
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'php curl missing'];
    }

    $url = 'http://' . $config['daemon']['host'] . ':' . $config['daemon']['port'];
    $payload = json_encode([
        'jsonrpc' => '1.0',
        'id' => 'cc-mine-worker-claim',
        'method' => $method,
        'params' => $params,
    ]);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
    curl_setopt($ch, CURLOPT_USERPWD, $config['daemon']['user'] . ':' . $config['daemon']['pass']);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    $response = curl_exec($ch);
    if ($response === false) {
        $error = curl_error($ch);
        curl_close($ch);
        return ['ok' => false, 'error' => $error];
    }
    curl_close($ch);

    $decoded = json_decode($response, true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'error' => 'invalid_json_response'];
    }
    if (!empty($decoded['error'])) {
        return ['ok' => false, 'error' => 'rpc_error'];
    }
    return ['ok' => true, 'result' => array_key_exists('result', $decoded) ? $decoded['result'] : null];
}

$configPath = findConfigPath();
if ($configPath === null) {
    fail('conf.php not found', 500);
}
$config = [];
@include $configPath;
if (!isset($config) || !is_array($config)) {
    fail('invalid conf.php', 500);
}
applyCoinRuntimeConfig($config);

$dashboard = isset($config['dashboard']) && is_array($config['dashboard']) ? $config['dashboard'] : [];
if (array_key_exists('minerInteractEnabled', $dashboard) && empty($dashboard['minerInteractEnabled'])) {
    fail('interact disabled', 403);
}

$input = readJsonInput();
$worker = trim((string)valueOr($input, 'worker', ''));
$action = trim((string)valueOr($input, 'action', ''));
$value = normalizeText((string)valueOr($input, 'value', ''));
$signature = trim((string)valueOr($input, 'signature', ''));
$clientHash = strtolower(trim((string)valueOr($input, 'messageHash', '')));

if ($worker === '' || strlen($worker) > 128) {
    fail('invalid worker');
}
if ($signature === '' || strlen($signature) > 512) {
    fail('invalid signature');
}
if ($action !== 'worker-name' && $action !== 'message-to-the-world') {
    fail('invalid action');
}
if ($action === 'worker-name') {
    $value = trim($value);
    if (!preg_match('/^[A-Za-z0-9 _-]{1,20}$/', $value)) {
        fail('invalid worker-name');
    }
} else {
    if (array_key_exists('minerMessagesEnabled', $dashboard) && empty($dashboard['minerMessagesEnabled'])) {
        fail('messaging disabled', 403);
    }
    $value = trim($value);
    if ($value === '') {
        fail('empty message');
    }
    if (utf8Length($value) > 5000) {
        fail('message too long');
    }
}

$coin = coinKeyFromConfig($config);
$canonical = canonicalClaimText($coin, $worker, $action, $value);
$hash = hash('sha256', $canonical);
if ($clientHash !== '' && !hash_equals($hash, $clientHash)) {
    fail('sign message mismatch');
}

$profilesDir = workerProfilesRoot($config, $configPath) . DIRECTORY_SEPARATOR . $coin;
$profileInfo = loadProfileByWorker($profilesDir, $worker);
if ($profileInfo === null) {
    fail('unknown worker', 404);
}

$rpc = daemonRpc($config, 'verifymessage', [$worker, $signature, $hash]);
if (empty($rpc['ok'])) {
    fail('verifymessage failed', 502);
}
if (empty($rpc['result'])) {
    fail('signature rejected', 403);
}

$claim = [
    'version' => 1,
    'ts' => time(),
    'frontendStatus' => 'signature accepted',
    'coin' => $coin,
    'worker' => $worker,
    'workerKey' => $profileInfo['key'],
    'action' => $action,
    'valueBase64' => base64_encode($value),
    'signMessage' => $hash,
    'signature' => $signature,
];

list($queued, $queueInfo) = enqueueInteractClaim($claim);
if (!$queued) {
    fail($queueInfo, 500);
}

respond(true, [
    'action' => $action,
    'worker' => $worker,
    'messageHash' => $hash,
    'queued' => true,
    'claimFile' => $queueInfo,
    'message' => 'signature accepted; waiting for monitor publication'
]);
