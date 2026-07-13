# CC-MINE Dashboard Manual

Welcome to CC-MINE. This dashboard lets you observe a live cryptocurrency mining router while it is working. Every value represents real activity between miners, CC-MINE and the blockchain node.

You do not need to own cryptocurrency to use this manual. Understanding should come first.

## [ui_language] Language
Choose the language used by dashboard labels and explanations.

The English file is the canonical source. A translation keeps the same technical tags between square brackets and translates only the title and text. This lets communities maintain their own language without changing the dashboard code.

## [ui_sections] Sections
Use this menu to jump directly to one of the live dashboard sections.

Each section presents a different part of the mining process: the software itself, the active block, connected workers, recent summaries, blocks found and operational events.

## [ui_manual_help] Manual / dashboard help
The dashboard is its own interactive manual. Click an underlined heading or column label to open the explanation that belongs to it.

## [ui_click_for_help] Click for an explanation
This label is interactive. Click it to learn what the value means, why it exists and what an operator should normally expect to see.

## [instructions_miners] Instructions for miners
Connect your miner to `stratum+tcp://{{stratumHost}}:{{stratumPort}}`.

Use your payout address as the worker name. CC-MINE uses that address to create the block reward output when worker-direct mining is active. The mining algorithm is `{{miningAlgorithm}}`.

Some miners support a password difficulty such as `d=0.01`. Leave it empty unless the operator asked you to use a specific value. CC-MINE can remember a suitable starting difficulty for returning workers.

A connected miner may need some time before its first submit appears. Receiving work already means the miner has joined the pool and can start searching.

## [section_overall] Overall summary
This section is the control panel of CC-MINE. It combines the most important information about the running software, pool configuration, submitted work, queue activity and connections.

A visitor can use it to understand whether the pool is alive. An operator can use it to spot unusual behaviour before inspecting the more detailed sections below.

## [overall_monitor] Monitor
The monitor is the front-end of CC-MINE. It is the page you are looking at. It observes log and state information but does not participate in mining or decide whether a block is valid.

This line shows the monitor software version and its uptime. The uptime starts again when the monitor is restarted, for example after maintenance or an update.

The source code should be available in the CommunityCoins software library:

`https://git.communitycoins.org/Communitycoins.Rooty/CC-MINE`

Open source allows operators, miners and visitors to inspect how the dashboard reaches its conclusions.

## [overall_cc_mine] CC-MINE
CC-MINE is the Stratum server between miners and the cryptocurrency node. It gives miners current block work, receives their submits and forwards useful block candidates to Core.

This line identifies the active coin and the public Stratum address:

`coin={{coin}} url=stratum+tcp://{{stratumHost}}:{{stratumPort}}`

A miner connects to this URL; normal website visitors do not.

## [overall_config] Config
This line shows a small selection of settings that determine how the pool behaves.

`poolTarget` is the minimum share difficulty normally assigned to miners. In `mode=auto`, CC-MINE derives it from the current network difficulty using `autoFraction`. `targetBlockSeconds` is the block interval intended by the coin protocol.

A miner repeatedly hashes the current block data together with a changing nonce. Every result is compared with a target. Difficulty is a convenient way to express how rare a sufficiently good result must be: higher difficulty means more attempts are expected before one succeeds.

Share difficulty controls how often a miner reports useful intermediate work to CC-MINE. Network difficulty controls whether a result is a real blockchain block. Changing share difficulty does not change the miner's underlying chance of finding a block.

## [overall_periodic] Periodic
CC-MINE periodically sends fresh work from its cached block template. This acts as a heartbeat and helps miners stay synchronized even when no new block has appeared for some time.

Periodic work does not by itself request a new block template from Core and does not imply that earlier valid work must be abandoned.

## [overall_reconnect] Reconnect
This optional safety mechanism can close a silent connection after the displayed timeout.

It is only intended for workers that previously submitted regularly and then stopped unexpectedly. Closing the connection lets the miner establish a clean Stratum session. It is not a punishment or a worker ban.

If the feature is disabled, CC-MINE simply keeps the connection open and continues sending periodic work.

## [overall_core_throttle] Core throttle
Every valid miner submit could be reconstructed and sent to the blockchain node. A very fast miner, however, may produce far more candidates than Core should be asked to examine immediately.

Core throttle limits direct `submitblock` calls. Work arriving too soon is accepted by CC-MINE and placed in the throttle queue instead of being discarded.

`min` is the minimum interval between direct Core submissions. `acceptedCooldown` is the pacing period after a worker has found an accepted block. It helps the pool respect the coin's intended block rhythm while still preserving later candidates.

## [overall_achievements] Achievements
Achievements are blockchain blocks credited to workers seen by this CC-MINE instance.

A block can be found by a direct Core submit or recovered later from the throttle queue. The totals therefore show actual successful mining results, not ordinary pool shares.

Because mining is probabilistic, achievements do not arrive at perfectly regular intervals. A small miner can occasionally be lucky, while a powerful miner can experience a long gap.

## [overall_submits] Submits
A submit is a miner's report that it found work meeting the assigned share difficulty.

`submits=` is the total. `direct+` was sent directly to Core. `throttled+` was accepted by CC-MINE but deferred to protect and pace Core. `stale` was already obsolete and could no longer contribute to the current blockchain tip.

The first three classifications account for how CC-MINE initially handled each valid submit. Later queue processing is shown separately under Flush and Throttle queue.

## [overall_flush] Flush
Flush shows what happened when deferred throttle-queue candidates were later presented to Core.

A flushed candidate may be accepted as a block, rejected because its hash is not strong enough for the network, or become stale because another block changed the chain tip first.

These counters describe a later processing stage. They should not be added to the original submit classifications because the same work was already counted when it entered the queue.

## [overall_throttle_queue] Throttle queue
The throttle queue temporarily stores valid candidates that CC-MINE deliberately did not send to Core immediately.

`added` counts entries placed in the queue. `stalePurged` counts entries removed after an external or newer block made their previous hash obsolete. `cleared` counts entries removed when queue state is deliberately reset, for example after an accepted local block.

A large queue can be normal when a very powerful miner joins a low-difficulty network. A queue that keeps growing without being flushed or purged deserves investigation.

The queue protects Core without throwing away every delayed chance.

## [overall_connections] Connections
This line summarizes Stratum connection activity observed by the monitor.

`connected` is the number of connections currently considered active. `disconnects` counts closed connections seen since the monitor started. `reconnects` counts deliberate submit-silence connection resets.

Miners may open more than one TCP connection or reconnect automatically. A disconnect is therefore not automatically a fault, especially when the worker soon appears active again.

## [overall_last_summary] Last summary
CC-MINE periodically writes a compact statistical summary. This line shows the time of the most recent summary together with selected activity indicators such as estimated hashrate and the largest submit gap.

The timestamp is converted to the browser's local time. A visitor in Canada and an operator in Europe therefore see the same event in their own time zone.

If this line stops updating while the rest of the server should be active, inspect the monitor and CC-MINE processes.

## [section_round] Current block / round
Mining happens in rounds. A round begins when CC-MINE receives a block template with a particular previous-block hash and ends when the chain tip changes.

This section shows the work miners are currently attempting, how long the round has lasted and what CC-MINE has done with submits during that round.

## [round_height] Height
Height is the position of the block currently being mined in the blockchain.

The genesis block is at the beginning; each accepted block increases the height by one. When this number changes, miners must work on a new block template.

## [round_job] Job
The job id is CC-MINE's short reference for a particular piece of Stratum work.

It links a miner submit to the exact coinbase, previous hash, block height and difficulty that were issued. The job id is also embedded in CC-MINE's coinbase text, which makes later forensic comparison with the blockchain possible.

A job belongs to the worker and connection for which it was created.

## [round_age] Age
Age shows how long the current block template has been active.

A young round started recently. An old round means no competing block has changed the chain tip for some time. Mining remains probabilistic, so a round can be much shorter or longer than the protocol target without anything being broken.

## [round_difficulty] Difficulty
This is the network or template difficulty reported by Core for the current block.

Network difficulty defines the quality a hash must have to create a real blockchain block. It is adjusted by the coin protocol, not by CC-MINE.

A miner tests different nonces and produces hashes. Most are ordinary failures. A hash that crosses the network target can become the next block, provided it is based on the current chain tip.

Difficulty does not predict when the next block will appear; it describes the probability of success for each hash attempt.

## [round_oeru_mode] OERU mode
Oerushield is an optional eGulden-specific certification mechanism. This row is only shown when Oerushield is configured for the active coin.

`worker-direct` means the coinbase reward is assigned directly to the worker address. `certified-pool` means the certified pool address and OERU proof rules determine the coinbase structure for that block.

Oerushield is coin-specific and is not part of ordinary Stratum mining for other CommunityCoins.

## [round_round_submits] Round submits
These counters cover submits received during the current block round only.

They help operators distinguish long-term totals from what is happening on the present previous hash. When a new block starts, the round counters begin again.

A sudden increase usually means a powerful miner has joined or the assigned share difficulty is low for that worker.

## [round_throttle_queue] Throttle queue
This is the number of deferred candidates currently waiting for the active round.

Only candidates based on the current previous hash can remain useful. When the chain tip changes, old queue entries become stale and are purged.

The queue size is therefore temporary operational state, not a backlog that should survive indefinitely.

## [round_flush_status] Flush status
Flush status tells whether CC-MINE is waiting, actively presenting deferred candidates to Core, or has no useful queue work available.

Flushing normally begins after the configured pacing time. This prevents a high-hashrate worker from producing blocks much faster than the coin's intended target interval solely because the network difficulty is temporarily very low.

## [round_round_flush] Round flush
These counters show throttle-queue processing during the current round.

They separate candidates submitted to Core from the resulting classifications. A flush submit is an attempt; an accepted flush is a block. Most attempts on a normally competitive network will not meet network difficulty.

## [round_last_flush] Last flush
This records the most recent throttle-queue action for the current round.

It helps an operator see whether deferred work is actually progressing. A recent value is expected while a queue is active; an old value with a growing queue may indicate that flush timing or Core communication needs attention.

## [section_workers] Workers & achievements
This table shows workers seen today, including connected miners that have not yet produced a submit.

A worker is normally identified by its payout address. The table combines current connection state, assigned difficulty, submit classifications and blocks credited to that address.

It is an operational daily view, not a permanent account ledger.

## [workers_worker] worker
The worker is the miner identity presented during Stratum authorization. In CC-MINE this is normally a valid payout address.

The dashboard shortens the visible value to keep the table readable, but CC-MINE retains the full address for job ownership and coinbase construction.

## [workers_status] status
Status summarizes the worker's most recently observed connection state.

`connected` means CC-MINE has supplied work on an open session. `active` generally means recent submit activity was observed. A worker may be connected for a long time before finding its first share.

Because miners can reconnect quickly, status is an observation rather than a permanent judgment about the device.

## [workers_last_seen] last seen
This is the time since CC-MINE last observed relevant activity from the worker, such as authorization, work delivery or a submit.

For a low-hashrate miner, a long submit gap can be normal. The worker can still be mining valid work even when no share has recently crossed the assigned target.

## [workers_diff] diff
This is the internal share difficulty assigned to the worker.

Share difficulty determines how frequently the miner is expected to report qualifying work to CC-MINE. It is separate from network difficulty and does not change the probability that the miner finds a real block.

CC-MINE can remember a safe worker-specific starting difficulty across reconnects. Some scrypt firmware uses a different wire scale, while CC-MINE keeps its internal calculations in one consistent scale.

## [workers_submits] submits=
This is the total number of valid submits observed for the worker today.

It equals the initial classifications shown in `direct+`, `throttled+` and `stale`. Queue resolution happens later and is displayed separately under `flushed`.

A high submit count is not the same as a high block count. Shares mainly prove that the miner is working and communicating.

## [workers_direct] direct+
These submits were reconstructed and sent directly to Core.

Core then decides whether the candidate is a real block, a high-hash result that does not meet network difficulty, stale, duplicate or otherwise invalid.

Direct submission is rate-limited to protect the node and to pace accepted blocks after a worker has just found one.

## [workers_throttled] throttled+
These valid submits were accepted by CC-MINE but not sent to Core immediately.

They were placed in the throttle queue because another direct submission was too recent or because the same worker was still inside its accepted-block cooldown period.

Throttling is not a rejection. It is delayed handling designed to protect Core and preserve useful work.

## [workers_stale] stale
A stale submit is based on work that is no longer current.

This usually happens because another block changed the chain tip before the miner's result arrived. The submit may have been perfectly valid for the old round, but it cannot extend the blockchain that Core now considers current.

Stale work is discarded rather than queued. A small amount is normal around block transitions; a persistent high stale rate may indicate latency, old-job processing or synchronization trouble.

## [workers_flushed] flushed
This counts previously throttled queue items that later left the deferred queue.

Some were presented to Core. Others became obsolete when a new block changed the previous hash or when the queue was cleared after an accepted block.

Because these items were already counted under `throttled+`, `flushed` is a queue-resolution metric and is not added to `submits=`.

## [workers_blocks_found] blocks found
These are accepted blockchain blocks credited to the worker.

The count combines direct discoveries and blocks recovered through throttleFlush. Coinbase and job information provide independent evidence of which worker's job produced the block.

Mining luck varies. Blocks found should be evaluated over long periods, not as a guarantee based on a short hashrate sample.

## [workers_last] last classification
This is the most recent operational classification recorded for the worker.

Typical values include `direct`, `throttled`, `stale`, `flushed`, `work-sent` and `authorized`. It answers the simple question: what did CC-MINE most recently observe or do for this worker?

## [section_summary] 5-minute summaries
These rows condense activity into regular intervals so an operator can recognize trends without reading raw logs.

They show estimated hashrate, submit classifications, accepted blocks, queue activity and timing gaps. The daily table resets when the monitor archives its logs at midnight.

A summary is an operational estimate, not blockchain consensus data.

## [summary_time] time
The browser-local time at which the summary interval ended.

The underlying logs also contain an absolute Unix timestamp, allowing the same event to be displayed correctly in any visitor's local time zone.

## [summary_height] height
The active template height at summary time.

If multiple blocks were found during the interval, this value represents the height current when the summary was written, not necessarily every height covered by that row.

## [summary_mode] mode
This shows the active payout/certification mode at summary time.

For ordinary coins this is normally `worker-direct`. On an Oerushield-enabled eGulden pool it may switch to `certified-pool` according to the parent block's certification state.

## [summary_elapsed] elapsed
The actual duration represented by the summary row.

It is normally close to five minutes, but process startup, restart or scheduling delays can make an interval shorter or longer.

## [summary_mh_s] MH/s
This is an estimated nominal hashrate derived from submitted share difficulty over the interval.

It is useful for seeing trends, but it is not a direct hardware measurement. Short intervals, luck and changing share difficulty can make it differ from the miner's own display.

Hashrate describes attempts per second, not guaranteed blocks per second.

## [summary_submits] submits
The total valid submits received during the interval.

This should correspond to the interval's direct, throttled and stale initial classifications. It is separate from later queue flush outcomes.

## [summary_direct] direct
The number of submits sent directly to Core during the interval.

A direct submit is an attempt to have Core evaluate a reconstructed block candidate. Most direct submits are expected not to become blocks unless the worker's share difficulty is at or above network difficulty.

## [summary_throttled] throttled
The number of valid submits deferred into the throttle queue during the interval.

A high number can be entirely normal when a powerful rig mines a low-difficulty coin. The queue exists so these submits do not flood Core.

## [summary_stale] stale
The number of submits identified as obsolete during the interval.

Stale work is not sent to Core and is not stored for later use. It records the unavoidable race between miners, networks and new block templates.

## [summary_acccd] accCD
Accepted-block cooldown counts submits throttled because the same worker recently found an accepted block.

This is the pool's block-pacing mechanism. It allows the blockchain to follow its intended target interval even when one miner is vastly more powerful than the current network difficulty requires.

New-current-prevhash work is queued during the cooldown; old accepted-prevhash work is stale and discarded.

## [summary_corecd] coreCD
Core-submit cooldown counts submits throttled because another candidate was sent to Core too recently.

This is short-term node protection. It prevents bursts of repeated `submitblock` calls while allowing deferred candidates to remain available in the throttle queue.

## [summary_accepted] accepted
The number of blocks accepted by Core during the interval.

Acceptance means the node considered the reconstructed block valid for its current chain tip. The block may still need additional confirmations before it is considered deeply settled.

## [summary_flushblocks] flushBlocks
The number of accepted blocks recovered from throttleFlush during the interval.

These blocks demonstrate why deferred work is preserved: a candidate that was intentionally held back can still become the winning block when its pacing time arrives.

## [summary_queue] queue
This summarizes throttle-queue size or activity at the end of the interval.

Compare it with throttled submits, flush activity and stale purges to understand whether the queue is growing, being processed or being invalidated by external blocks.

## [summary_maxgap] maxGap
This is the largest observed gap between submits during the interval.

For a fast worker, an unexpectedly large gap can indicate a stalled miner or connection. For a small worker, long gaps may be statistically normal because finding a share is probabilistic.

## [summary_lastage] lastAge
This records how old the most recent submit was when the summary was written.

It is mainly a diagnostic value. It should not be interpreted as proof that a miner is disconnected, because a low-hashrate miner can continue working for a long time without finding a qualifying share.

## [section_explorer] Compact explorer
The compact explorer lists recently observed blocks credited by CC-MINE.

It is not a replacement for a full blockchain explorer. Its purpose is to connect pool events with block height, difficulty and the worker that extracted the block.

## [explorer_block_height] Block Height
The blockchain height of the accepted block.

Height provides a stable position in chain history and lets an operator compare the dashboard entry with Core or an external explorer.

## [explorer_age] Age
How much time has passed since the block was observed.

The value is calculated in the viewer's browser, so visitors in different time zones can still interpret the event consistently.

## [explorer_difficulty] Difficulty
The network difficulty associated with the observed block.

Difficulty may stay unchanged across several blocks. The dashboard repeats or carries the value forward so each row remains understandable on its own.

## [explorer_extracted_by] Extracted By
The worker or address credited with extracting the block.

For worker-direct mining this normally matches the reward destination encoded in the coinbase transaction. Certified-pool mode may intentionally use the pool's certified address instead.

## [section_events] Live events
Live events show recent operational changes as they happen.

Examples include new templates, work sent, direct submits, throttling, stale work, accepted blocks, queue activity and meaningful disconnects. The list is designed for observation, not as a complete audit log.

## [events_time] time
The browser-local time at which the event occurred.

CC-MINE logs retain a readable server timestamp together with Unix time. This preserves human-readable files while allowing universal local-time display.

## [events_type] type
The event category groups similar activity.

Typical types include `work-sent`, `direct`, `throttled`, `stale`, `achievement`, `new template` and `disconnect`. The category makes a busy event stream easier to scan.

## [events_event] event
A short description of what happened.

This field may include a block height, queue reason, worker, timeout or classification. For detailed forensic analysis, use the structured logs and the job id embedded in CC-MINE's coinbase text.

---

Understanding how a system works is more important than owning a token that uses it.

Proof of Work makes computational effort independently verifiable. Open source makes the rules inspectable. Community operation makes responsibility visible.

Knowledge is the first investment.
