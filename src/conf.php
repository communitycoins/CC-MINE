<?php
// conf.php
// Local deployment overrides for CC-MINE.
// Keep coin-specific and private settings here so cc-mine.php stays generic.

$config['meta']['coin'] = 'boli';

$config['coins']['boli'] = [
    // Optional display metadata. Never affects consensus.
    'name' => 'bolivarcoin',
    'symbol' => 'BOLI',

    // RPC daemon endpoint for this coin.
    'rpcHost' => '127.0.0.1',
    'rpcPort' => 3891,
    'rpcUser' => 'ccuser',
    'rpcPassword' => 'ccpass',

    // Stratum listener for this coin.
    'stratumPort' => 3894,

    // Coinbase/reward handling.
    'poolRewardAddress' => 'bb3CqLSGxgMgZj1XAiYLga6uHVsnCpVf8k',
    'rewardScriptPubKey' => '',
    'coinbaseTag' => 'https://communitycoins.org/CC-MINE|',

    // Required when CC-MINE locally decodes Base58 payout/worker addresses.
    // BOLI address decodes with version byte 85.
    'addressVersions' => [
        'p2pkh' => [85],
        'p2sh' => [],
    ],

    // Chain specifics / future multi-mine routing metadata.
    'algo' => 'x11',
    'targetBlockSeconds' => 3 * 60,
    'coreSubmitThrottle' => [
        'enabled' => true,
        'minSecondsBetweenCoreSubmits' => 10,
        'acceptedBlockCooldownSeconds' => 10 * 60,  // Effectively limits block-interval
    ],    

    'noSubmitDisconnectEscalation' => [ 
        'enabled' => true,
        'triggerAfter' => 2,
        'firstProbeNetworkFraction' => 0.25,
        'factor' => 10,
        'maxNetworkFraction' => 1.0,
        'bulldozerLimit' => 20000,
        'coalesceSeconds' => 20, // When multiple workers origin from the same id but different connections
        'minSecondsBetweenEscalations' => 60,
        'ignoreNoSubmitAfterWorkerSubmitSeconds' => 300,
    ],

    'noSubmitDisconnectEscalation' => [
        'enabled' => false,   // disables disconnections when no submits appear (triggerAfter)
    ],

    'periodicNotify' => [
        'enabled' => true,
        'seconds' => 30,
        'cleanJobs' => false,
    ],

    'debugSettings' => [
        'DEBUG_HEADER' => true,
        'DEBUG_HEADER_EQUIVALENCE' => false,
        'DEBUG_2' => true,
        'DEBUG_2_SUMMARY_SECONDS' => 300,
        'DEBUG_CORE_PRECHECK' => false,
        'DEBUG_CORE_SUBMITHEADER' => false,
        'DEBUG_STRATUM_DEBUG' => true,
        'DEBUG_LOCAL_POW' => false,
    ],

];

?>