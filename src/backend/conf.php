<?php
// conf.php (EFL example)
// Local deployment overrides for CC-MINE.
// Keep coin-specific and private settings here so CC-MINE.php stays generic.

$config['meta']['coin'] = 'efl';
$config['dashboard'] = [
    'language' => 'nederlands',

    // Empty or omitted: "<coin name> CC-MINE Dashboard".
    'brand' => 'eGulden CC-MINE Dashboard',

    // Optional lines below "Solo mining router".
    'donationText1' => 'Help mee om deze publieke miningrouter beschikbaar te houden',
    'donationText2' => 'Ondersteun eGulden en CommunityCoins',

    // Header gradient.
    'brandColor' => '#0e66b7',
    'brandColorEnd' => '#123c71',

    // Dashboard accents and statuses.
    'accentColor' => '#54b9ff',
    'liveColor' => '#22ff82',
    'warningColor' => '#fff24a',
    'dangerColor' => '#ff5d73',
];

$config['coins']['efl'] = [
    // Optional display metadata. Never affects consensus.
    'name' => 'eGulden',
    'symbol' => 'EFL',

    // RPC daemon endpoint for this coin.
    'rpcHost' => '127.0.0.1',
    'rpcPort' => 21015, 
    'rpcUser' => '',
    'rpcPassword' => '',

    // Stratum listener for this coin. Make sure this is accessable or change it
    'stratumPort' => 11016,

    // Coinbase/reward handling.
    'poolRewardAddress' => 'LftmXnJzGa4FtFiyJT5eURTm3HEtzW2BCM', 
    'rewardScriptPubKey' => '',
    'coinbaseTag' => 'https://communitycoins.org/CC-MINE|',

    // Required when CC-MINE locally decodes Base58 payout/worker addresses.
    // EFL address decodes with version byte 48.
    'addressVersions' => [
        'p2pkh' => [48],
        'p2sh' => [],
    ],

    // Chain specifics / future multi-mine routing metadata.
    'algo' => 'scrypt',
    'targetBlockSeconds' => 2 * 60,
    'coreSubmitThrottle' => [
        'enabled' => true,
        'minSecondsBetweenCoreSubmits' => 10,
        'acceptedBlockCooldownSeconds' => 2 * 60,
    ],    
    
    'periodicNotify' => [
        'enabled' => true,
        'seconds' => 60,
        'cleanJobs' => false,
    ],

    'noSubmitReconnect' => [
        'enabled' => true,
        'seconds' => 300,
        'minSubmits' => 1,
    ],

    'throttleFlush' => [
        'enabled' => true,
        'flushSpeed' => 1,
        'maxQueue' => 500,
        'afterSeconds' => null,
    ],

    'debugSettings' => [
        'DEBUG_HEADER' => true,
        'DEBUG_HEADER_EQUIVALENCE' => false,
        'DEBUG_2' => true,
        'DEBUG_2_SUMMARY_SECONDS' => 300,
        'DEBUG_STRATUM_DEBUG' => true,
    ],

    'sharePacing' => [
        'enabled' => true,
    ],


    'oeruShield' => [
        'privateKey' => '',
        'address' => '',
        'certifyAtParentOeruHeight' => 5,
    ],

];

?>