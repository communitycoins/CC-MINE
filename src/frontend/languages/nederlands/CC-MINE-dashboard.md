# CC-MINE Dashboardhandleiding

Welkom bij CC-MINE. Dit dashboard laat je meekijken met een live cryptocurrency-miningrouter terwijl hij aan het werk is. Iedere waarde vertegenwoordigt echte activiteit tussen miners, CC-MINE en de blockchainnode.

Je hoeft geen cryptocurrency te bezitten om deze handleiding te gebruiken. Begrijpen komt eerst.

## [ui_language] Taal
Kies de taal die wordt gebruikt voor dashboardlabels en uitlegteksten.

Het Engelse bestand is de canonieke bron. Een vertaling behoudt dezelfde technische tags tussen vierkante haken en vertaalt alleen de titel en de tekst. Zo kunnen communities hun eigen taal onderhouden zonder de dashboardcode te wijzigen.

## [ui_sections] Secties
Gebruik dit menu om direct naar één van de live dashboardsecties te springen.

Iedere sectie toont een ander deel van het miningproces: de software zelf, het actieve block, verbonden workers, recente samenvattingen, gevonden blocks en operationele gebeurtenissen.

## [ui_manual_help] Handleiding / dashboardhulp
Het dashboard is zijn eigen interactieve handleiding. Klik op een onderstreepte kop of kolomnaam om de uitleg te openen die daarbij hoort.

## [ui_click_for_help] Klik voor uitleg
Dit label is interactief. Klik erop om te leren wat de waarde betekent, waarom hij bestaat en wat een operator normaal gesproken mag verwachten.

## [instructions_miners] Instructies voor miners
Verbind je miner met `stratum+tcp://{{stratumHost}}:{{stratumPort}}`.

Gebruik je uitbetalingsadres als workernaam. CC-MINE gebruikt dat adres om de blockbeloning aan te maken wanneer worker-direct mining actief is. Het miningalgoritme is `{{miningAlgorithm}}`.

Sommige miners ondersteunen een password-difficulty zoals `d=0.01`. Laat dit leeg tenzij de operator je heeft gevraagd een specifieke waarde te gebruiken. CC-MINE kan voor terugkerende workers een geschikte startdifficulty onthouden.

Een verbonden miner kan enige tijd nodig hebben voordat de eerste submit verschijnt. Het ontvangen van werk betekent al dat de miner is aangesloten bij de pool en kan beginnen met zoeken.

## [section_overall] Algemeen overzicht
Deze sectie is het controlepaneel van CC-MINE. Zij bundelt de belangrijkste informatie over de draaiende software, poolconfiguratie, ingediend werk, wachtrijactiviteit en verbindingen.

Een bezoeker kan hiermee zien of de pool leeft. Een operator kan hiermee ongewoon gedrag herkennen voordat hij de detailsecties eronder bekijkt.

## [overall_monitor] Monitor
De monitor is de voorkant van CC-MINE. Het is de pagina waar je nu naar kijkt. Hij observeert log- en statusinformatie, maar doet zelf niet mee aan mining en beslist niet of een block geldig is.

Deze regel toont de softwareversie van de monitor en de uptime. De uptime begint opnieuw wanneer de monitor wordt herstart, bijvoorbeeld na onderhoud of een update.

De broncode hoort beschikbaar te zijn in de softwarebibliotheek van CommunityCoins:

`https://git.communitycoins.org/Communitycoins.Rooty/CC-MINE`

Open source maakt het voor operators, miners en bezoekers mogelijk om te controleren hoe het dashboard tot zijn conclusies komt.

## [overall_cc_mine] CC-MINE
CC-MINE is de Stratum-server tussen miners en de cryptocurrencynode. Hij geeft miners actueel blockwerk, ontvangt hun submits en stuurt bruikbare blockkandidaten door naar Core.

Deze regel toont de actieve coin en het publieke Stratum-adres:

`coin={{coin}} url=stratum+tcp://{{stratumHost}}:{{stratumPort}}`

Een miner verbindt met deze URL; gewone websitebezoekers niet.

## [overall_config] Config
Deze regel toont een kleine selectie instellingen die bepalen hoe de pool zich gedraagt.

`poolTarget` is de minimale share difficulty die normaal aan miners wordt toegewezen. In `mode=auto` leidt CC-MINE deze waarde af uit de actuele network difficulty met behulp van `autoFraction`. `targetBlockSeconds` is het blockinterval dat het coinprotocol beoogt.

Een miner hasht steeds opnieuw de actuele blockdata samen met een veranderende nonce. Iedere uitkomst wordt vergeleken met een target. Difficulty is een handige manier om uit te drukken hoe zeldzaam een voldoende goede uitkomst moet zijn: een hogere difficulty betekent dat er gemiddeld meer pogingen nodig zijn voordat er één slaagt.

Share difficulty bepaalt hoe vaak een miner nuttig tussenwerk aan CC-MINE rapporteert. Network difficulty bepaalt of een uitkomst een echt blockchainblock is. Het wijzigen van share difficulty verandert de onderliggende kans van de miner om een block te vinden niet.

## [overall_periodic] Periodiek
CC-MINE stuurt periodiek vers werk op basis van zijn gecachete blocktemplate. Dit werkt als een heartbeat en helpt miners gesynchroniseerd te blijven, ook wanneer er al enige tijd geen nieuw block is verschenen.

Periodiek werk vraagt op zichzelf geen nieuw blocktemplate aan Core en betekent niet dat eerder geldig werk moet worden opgegeven.

## [overall_reconnect] Reconnect
Dit optionele veiligheidsmechanisme kan een stille verbinding sluiten na de weergegeven timeout.

Het is alleen bedoeld voor workers die eerder regelmatig submits instuurden en daarna onverwacht stilvielen. Door de verbinding te sluiten kan de miner een schone Stratum-sessie opbouwen. Het is geen straf en geen worker-ban.

Als deze functie is uitgeschakeld, houdt CC-MINE de verbinding gewoon open en blijft hij periodiek werk sturen.

## [overall_core_throttle] Core throttle
Iedere geldige miner-submit zou kunnen worden gereconstrueerd en naar de blockchainnode gestuurd. Een zeer snelle miner kan echter veel meer kandidaten produceren dan Core onmiddellijk zou moeten onderzoeken.

Core throttle beperkt directe `submitblock`-aanroepen. Werk dat te snel binnenkomt wordt door CC-MINE geaccepteerd en in de throttle queue geplaatst in plaats van weggegooid.

`min` is het minimale interval tussen directe Core-submits. `acceptedCooldown` is de pacing-periode nadat een worker een geaccepteerd block heeft gevonden. Deze helpt de pool het beoogde blockritme van de coin te respecteren terwijl latere kandidaten behouden blijven.

## [overall_achievements] Achievements
Achievements zijn blockchainblocks die zijn toegekend aan workers die door deze CC-MINE-instantie zijn gezien.

Een block kan worden gevonden via een directe Core-submit of later worden teruggewonnen uit de throttle queue. De totalen tonen daarom echte succesvolle miningresultaten, geen gewone poolshares.

Omdat mining probabilistisch is, verschijnen achievements niet met perfecte regelmaat. Een kleine miner kan soms geluk hebben, terwijl een krachtige miner een lange leegte kan meemaken.

## [overall_submits] Submits
Een submit is het bericht van een miner dat hij werk heeft gevonden dat voldoet aan de toegewezen share difficulty.

`submits=` is het totaal. `direct+` is direct naar Core gestuurd. `throttled+` is door CC-MINE geaccepteerd maar uitgesteld om Core te beschermen en te pacen. `stale` was al verouderd en kon niet meer bijdragen aan de huidige blockchain-tip.

De eerste drie classificaties beschrijven hoe CC-MINE iedere geldige submit in eerste instantie heeft behandeld. Latere wachtrijverwerking staat afzonderlijk onder Flush en Throttle queue.

## [overall_flush] Flush
Flush toont wat er gebeurde toen uitgestelde kandidaten uit de throttle queue later aan Core werden aangeboden.

Een geflushte kandidaat kan als block worden geaccepteerd, worden afgewezen omdat de hash niet sterk genoeg is voor de network difficulty, of stale worden omdat een ander block eerst de chain-tip veranderde.

Deze tellers beschrijven een latere verwerkingsstap. Ze moeten niet worden opgeteld bij de oorspronkelijke submitclassificaties, omdat hetzelfde werk al werd geteld toen het de wachtrij binnenkwam.

## [overall_throttle_queue] Throttle queue
De throttle queue bewaart tijdelijk geldige kandidaten die CC-MINE bewust niet onmiddellijk naar Core heeft gestuurd.

`added` telt de items die in de wachtrij zijn geplaatst. `stalePurged` telt items die zijn verwijderd nadat een extern of nieuwer block hun previous hash verouderd maakte. `cleared` telt items die zijn verwijderd wanneer de wachtrijstatus bewust wordt gereset, bijvoorbeeld na een lokaal geaccepteerd block.

Een grote wachtrij kan normaal zijn wanneer een zeer krachtige miner op een netwerk met lage difficulty aansluit. Een wachtrij die blijft groeien zonder geflusht of gepurged te worden verdient onderzoek.

De wachtrij beschermt Core zonder iedere uitgestelde kans weg te gooien.

## [overall_connections] Connections
Deze regel vat de Stratum-verbindingsactiviteit samen die de monitor heeft waargenomen.

`connected` is het aantal verbindingen dat momenteel als actief wordt beschouwd. `disconnects` telt gesloten verbindingen sinds de monitor startte. `reconnects` telt bewuste submit-silence connection resets.

Miners kunnen meer dan één TCP-verbinding openen of automatisch opnieuw verbinden. Een disconnect is daarom niet automatisch een fout, zeker niet wanneer de worker kort daarna weer actief lijkt.

## [overall_last_summary] Last summary
CC-MINE schrijft periodiek een compacte statistische samenvatting. Deze regel toont het tijdstip van de meest recente samenvatting samen met geselecteerde activiteitsindicatoren zoals geschatte hashrate en de grootste submit-gap.

Het tijdstip wordt omgezet naar de lokale tijd van de browser. Een bezoeker in Canada en een operator in Europa zien dezelfde gebeurtenis dus in hun eigen tijdzone.

Als deze regel stopt met bijwerken terwijl de rest van de server actief hoort te zijn, controleer dan de monitor- en CC-MINE-processen.

## [section_round] Huidig block / ronde
Mining gebeurt in rondes. Een ronde begint wanneer CC-MINE een blocktemplate ontvangt met een bepaalde previous-block hash en eindigt wanneer de chain-tip verandert.

Deze sectie toont aan welk werk miners momenteel werken, hoe lang de ronde al duurt en wat CC-MINE met submits in die ronde heeft gedaan.

## [round_height] Height
Height is de positie van het block waaraan momenteel wordt gemined in de blockchain.

Het genesisblock staat aan het begin; ieder geaccepteerd block verhoogt de height met één. Wanneer dit getal verandert, moeten miners aan een nieuw blocktemplate werken.

## [round_job] Job
De job id is de korte verwijzing van CC-MINE naar een specifiek stuk Stratum-werk.

Hij koppelt een miner-submit aan de exacte coinbase, previous hash, blockheight en difficulty die zijn uitgegeven. De job id wordt ook opgenomen in de coinbase-tekst van CC-MINE, waardoor latere forensische vergelijking met de blockchain mogelijk wordt.

Een job hoort bij de worker en de verbinding waarvoor hij is aangemaakt.

## [round_age] Age
Age toont hoe lang het huidige blocktemplate actief is.

Een jonge ronde is pas net begonnen. Een oude ronde betekent dat er al enige tijd geen concurrerend block is geweest dat de chain-tip veranderde. Mining blijft probabilistisch, dus een ronde kan veel korter of langer zijn dan het protocoltarget zonder dat er iets kapot is.

## [round_difficulty] Difficulty
Dit is de network of template difficulty die Core voor het huidige block rapporteert.

Network difficulty bepaalt welke kwaliteit een hash moet hebben om een echt blockchainblock te maken. Deze waarde wordt door het coinprotocol aangepast, niet door CC-MINE.

Een miner test verschillende nonces en produceert hashes. De meeste zijn gewone mislukkingen. Een hash die de network target overschrijdt kan het volgende block worden, mits hij gebaseerd is op de actuele chain-tip.

Difficulty voorspelt niet wanneer het volgende block verschijnt; het beschrijft de kans op succes per hashpoging.

## [round_oeru_mode] OERU mode
Oerushield is een optioneel eGulden-specifiek certificeringsmechanisme. Deze regel wordt alleen getoond wanneer Oerushield voor de actieve coin is geconfigureerd.

`worker-direct` betekent dat de coinbasebeloning direct aan het workeradres wordt toegekend. `certified-pool` betekent dat het gecertificeerde pooladres en de OERU-proofregels de coinbasestructuur voor dat block bepalen.

Oerushield is coin-specifiek en maakt geen deel uit van gewone Stratum-mining voor andere CommunityCoins.

## [round_round_submits] Round submits
Deze tellers hebben alleen betrekking op submits die tijdens de huidige blockronde zijn ontvangen.

Ze helpen operators onderscheid te maken tussen langetermijntotalen en wat er op de huidige previous hash gebeurt. Wanneer een nieuw block begint, beginnen de round counters opnieuw.

Een plotselinge stijging betekent meestal dat een krachtige miner is aangesloten of dat de toegewezen share difficulty voor die worker laag is.

## [round_throttle_queue] Throttle queue
Dit is het aantal uitgestelde kandidaten dat momenteel wacht voor de actieve ronde.

Alleen kandidaten die gebaseerd zijn op de huidige previous hash kunnen bruikbaar blijven. Wanneer de chain-tip verandert, worden oude wachtrij-items stale en gepurged.

De queue size is dus tijdelijke operationele toestand, geen achterstand die onbeperkt moet blijven bestaan.

## [round_flush_status] Flush status
Flush status vertelt of CC-MINE wacht, actief uitgestelde kandidaten aan Core aanbiedt, of geen bruikbaar wachtrijwerk beschikbaar heeft.

Flushing begint normaal na de ingestelde pacingtijd. Dit voorkomt dat een high-hashrate worker blocks veel sneller produceert dan het beoogde targetinterval van de coin, alleen omdat de network difficulty tijdelijk zeer laag is.

## [round_round_flush] Round flush
Deze tellers tonen de verwerking van de throttle queue binnen de huidige ronde.

Ze scheiden kandidaten die aan Core zijn aangeboden van de resulterende classificaties. Een flush submit is een poging; een accepted flush is een block. Op een normaal concurrerend netwerk zullen de meeste pogingen niet aan de network difficulty voldoen.

## [round_last_flush] Last flush
Dit registreert de meest recente throttle-queueactie voor de huidige ronde.

Het helpt een operator zien of uitgesteld werk werkelijk verwerkt wordt. Een recente waarde is verwacht wanneer een queue actief is; een oude waarde met een groeiende queue kan erop wijzen dat flush-timing of Core-communicatie aandacht nodig heeft.

## [section_workers] Workers & achievements
Deze tabel toont workers die vandaag zijn gezien, inclusief verbonden miners die nog geen submit hebben geproduceerd.

Een worker wordt normaal geïdentificeerd door zijn payout-adres. De tabel combineert huidige verbindingsstatus, toegewezen difficulty, submitclassificaties en blocks die aan dat adres zijn toegekend.

Het is een operationeel dagoverzicht, geen permanent accountboek.

## [workers_worker] worker
De worker is de miner-identiteit die tijdens Stratum-authorisatie wordt opgegeven. In CC-MINE is dit normaal een geldig payout-adres.

Het dashboard kort de zichtbare waarde in om de tabel leesbaar te houden, maar CC-MINE bewaart het volledige adres voor job-ownership en coinbaseconstructie.

## [workers_status] status
Status vat de meest recent waargenomen verbindingsstatus van de worker samen.

`connected` betekent dat CC-MINE werk heeft geleverd binnen een open sessie. `active` betekent meestal dat er recente submitactiviteit is waargenomen. Een worker kan lange tijd verbonden zijn voordat hij zijn eerste share vindt.

Omdat miners snel opnieuw kunnen verbinden, is status een observatie en geen permanent oordeel over het apparaat.

## [workers_last_seen] last seen
Dit is de tijd sinds CC-MINE voor het laatst relevante activiteit van de worker zag, zoals authorisatie, werklevering of een submit.

Voor een miner met lage hashrate kan een lange submit-gap normaal zijn. De worker kan nog steeds geldig werk minen, ook wanneer er recent geen share over de toegewezen target kwam.

## [workers_diff] diff
Dit is de interne share difficulty die aan de worker is toegewezen.

Share difficulty bepaalt hoe vaak de miner naar verwachting kwalificerend werk aan CC-MINE rapporteert. Zij staat los van network difficulty en verandert de kans niet dat de miner een echt block vindt.

CC-MINE kan een veilige worker-specifieke startdifficulty onthouden over reconnects heen. Sommige scrypt-firmware gebruikt een andere wire scale, terwijl CC-MINE zijn interne berekeningen in één consistente schaal houdt.

## [workers_submits] submits=
Dit is het totale aantal geldige submits dat vandaag voor de worker is waargenomen.

Het is gelijk aan de eerste classificaties die worden getoond in `direct+`, `throttled+` en `stale`. Queue resolution gebeurt later en wordt afzonderlijk weergegeven onder `flushed`.

Een hoog submit-aantal is niet hetzelfde als een hoog block-aantal. Shares bewijzen vooral dat de miner werkt en communiceert.

## [workers_direct] direct+
Deze submits zijn gereconstrueerd en direct naar Core gestuurd.

Core beslist daarna of de kandidaat een echt block is, een high-hash resultaat dat niet aan de network difficulty voldoet, stale, duplicate of op een andere manier ongeldig.

Directe submission wordt rate-limited om de node te beschermen en geaccepteerde blocks te pacen nadat een worker er net één heeft gevonden.

## [workers_throttled] throttled+
Deze geldige submits zijn door CC-MINE geaccepteerd maar niet onmiddellijk naar Core gestuurd.

Ze zijn in de throttle queue geplaatst omdat een andere directe submission te recent was of omdat dezelfde worker nog binnen zijn accepted-block cooldown-periode zat.

Throttling is geen afwijzing. Het is uitgestelde behandeling die Core beschermt en nuttig werk behoudt.

## [workers_stale] stale
Een stale submit is gebaseerd op werk dat niet meer actueel is.

Dit gebeurt meestal omdat een ander block de chain-tip veranderde voordat het resultaat van de miner arriveerde. De submit kan perfect geldig zijn geweest voor de oude ronde, maar hij kan de blockchain die Core nu als actueel beschouwt niet meer verlengen.

Stale werk wordt weggegooid in plaats van in de queue geplaatst. Een kleine hoeveelheid is normaal rond blockovergangen; een blijvend hoge stale-rate kan wijzen op latency, oude-jobverwerking of synchronisatieproblemen.

## [workers_flushed] flushed
Dit telt eerder gethrottelde queue-items die later de uitgestelde wachtrij hebben verlaten.

Sommige zijn aan Core aangeboden. Andere werden overbodig toen een nieuw block de previous hash veranderde of toen de queue na een geaccepteerd block werd opgeschoond.

Omdat deze items al onder `throttled+` zijn geteld, is `flushed` een queue-resolution metric en wordt hij niet opgeteld bij `submits=`.

## [workers_blocks_found] blocks found
Dit zijn geaccepteerde blockchainblocks die aan de worker zijn toegekend.

De telling combineert directe ontdekkingen en blocks die via throttleFlush zijn teruggewonnen. Coinbase- en jobinformatie leveren onafhankelijk bewijs van welke workerjob het block produceerde.

Mininggeluk varieert. Gevonden blocks moet je over langere perioden beoordelen, niet als garantie op basis van een korte hashrate-sample.

## [workers_last] last classification
Dit is de meest recente operationele classificatie die voor de worker is geregistreerd.

Typische waarden zijn `direct`, `throttled`, `stale`, `flushed`, `work-sent` en `authorized`. Het beantwoordt de eenvoudige vraag: wat heeft CC-MINE het laatst voor deze worker waargenomen of gedaan?

## [section_summary] 5-minuten samenvattingen
Deze rijen vatten activiteit samen in regelmatige intervallen, zodat een operator trends kan herkennen zonder ruwe logs te lezen.

Ze tonen geschatte hashrate, submitclassificaties, geaccepteerde blocks, queue-activiteit en timing-gaps. De dagtabel wordt gereset wanneer de monitor om middernacht zijn logs archiveert.

Een samenvatting is een operationele schatting, geen blockchainconsensusdata.

## [summary_time] time
De browserlokale tijd waarop het samenvattingsinterval eindigde.

De onderliggende logs bevatten ook een absolute Unix timestamp, waardoor dezelfde gebeurtenis correct kan worden weergegeven in de lokale tijdzone van iedere bezoeker.

## [summary_height] height
De actieve template height op het moment van de samenvatting.

Als er meerdere blocks tijdens het interval zijn gevonden, vertegenwoordigt deze waarde de height die actueel was toen de samenvatting werd geschreven, niet noodzakelijk iedere height die door die rij wordt gedekt.

## [summary_mode] mode
Dit toont de actieve payout- of certificeringsmodus op het moment van de samenvatting.

Voor gewone coins is dit normaal `worker-direct`. Op een Oerushield-enabled eGulden-pool kan dit overschakelen naar `certified-pool` afhankelijk van de certificeringsstatus van het parent block.

## [summary_elapsed] elapsed
De werkelijke duur die door de samenvattingsrij wordt vertegenwoordigd.

Deze is normaal ongeveer vijf minuten, maar processtart, restart of schedulingvertragingen kunnen een interval korter of langer maken.

## [summary_mh_s] MH/s
Dit is een geschatte nominale hashrate, afgeleid uit de ingediende share difficulty over het interval.

De waarde is nuttig om trends te zien, maar is geen directe hardwaremeting. Korte intervallen, geluk en veranderende share difficulty kunnen ervoor zorgen dat hij afwijkt van het display van de miner zelf.

Hashrate beschrijft pogingen per seconde, geen gegarandeerde blocks per seconde.

## [summary_submits] submits
Het totale aantal geldige submits dat tijdens het interval is ontvangen.

Dit hoort overeen te komen met de directe, gethrottelde en stale eerste classificaties van het interval. Het staat los van latere queue flush-uitkomsten.

## [summary_direct] direct
Het aantal submits dat tijdens het interval direct naar Core is gestuurd.

Een directe submit is een poging om Core een gereconstrueerde blockkandidaat te laten beoordelen. De meeste directe submits worden naar verwachting geen blocks, tenzij de share difficulty van de worker op of boven network difficulty ligt.

## [summary_throttled] throttled
Het aantal geldige submits dat tijdens het interval is uitgesteld naar de throttle queue.

Een hoog aantal kan volledig normaal zijn wanneer een krachtige rig een low-difficulty coin mined. De wachtrij bestaat zodat deze submits Core niet overspoelen.

## [summary_stale] stale
Het aantal submits dat tijdens het interval als verouderd is herkend.

Stale werk wordt niet naar Core gestuurd en wordt niet bewaard voor later gebruik. Het registreert de onvermijdelijke race tussen miners, netwerken en nieuwe blocktemplates.

## [summary_acccd] accCD
Accepted-block cooldown telt submits die zijn gethrottled omdat dezelfde worker recent een geaccepteerd block heeft gevonden.

Dit is het block-pacing mechanisme van de pool. Het laat de blockchain haar beoogde targetinterval volgen, zelfs wanneer één miner veel krachtiger is dan de huidige network difficulty vereist.

Nieuw werk op de actuele previous hash wordt tijdens de cooldown in de queue geplaatst; oud werk op de reeds geaccepteerde previous hash is stale en wordt weggegooid.

## [summary_corecd] coreCD
Core-submit cooldown telt submits die zijn gethrottled omdat een andere kandidaat te recent naar Core is gestuurd.

Dit is kortetermijnbescherming voor de node. Het voorkomt bursts van herhaalde `submitblock`-aanroepen terwijl uitgestelde kandidaten beschikbaar kunnen blijven in de throttle queue.

## [summary_accepted] accepted
Het aantal blocks dat tijdens het interval door Core is geaccepteerd.

Acceptatie betekent dat de node het gereconstrueerde block geldig vond voor zijn actuele chain-tip. Het block kan nog extra bevestigingen nodig hebben voordat het als diep bevestigd wordt beschouwd.

## [summary_flushblocks] flushBlocks
Het aantal geaccepteerde blocks dat tijdens het interval via throttleFlush is teruggewonnen.

Deze blocks laten zien waarom uitgesteld werk wordt bewaard: een kandidaat die bewust werd tegengehouden kan nog steeds het winnende block worden wanneer zijn pacingtijd aanbreekt.

## [summary_queue] queue
Dit vat de grootte of activiteit van de throttle queue samen aan het einde van het interval.

Vergelijk dit met gethrottelde submits, flush-activiteit en stale purges om te begrijpen of de queue groeit, verwerkt wordt of ongeldig wordt door externe blocks.

## [summary_maxgap] maxGap
Dit is de grootste waargenomen gap tussen submits tijdens het interval.

Voor een snelle worker kan een onverwacht grote gap wijzen op een vastgelopen miner of verbinding. Voor een kleine worker kunnen lange gaps statistisch normaal zijn omdat het vinden van een share probabilistisch is.

## [summary_lastage] lastAge
Dit registreert hoe oud de meest recente submit was toen de samenvatting werd geschreven.

Het is vooral een diagnostische waarde. Het moet niet worden geïnterpreteerd als bewijs dat een miner is losgekoppeld, omdat een low-hashrate miner lange tijd kan blijven werken zonder een kwalificerende share te vinden.

## [section_explorer] Compact explorer
De compact explorer toont recent waargenomen blocks die door CC-MINE zijn toegekend.

Hij is geen vervanging voor een volledige blockchain explorer. Het doel is poolgebeurtenissen te verbinden met blockheight, difficulty en de worker die het block heeft geëxtraheerd.

## [explorer_block_height] Block Height
De blockchainheight van het geaccepteerde block.

Height geeft een stabiele positie in de chain history en laat een operator de dashboardregel vergelijken met Core of een externe explorer.

## [explorer_age] Age
Hoeveel tijd is verstreken sinds het block werd waargenomen.

De waarde wordt berekend in de browser van de kijker, zodat bezoekers in verschillende tijdzones de gebeurtenis toch consistent kunnen interpreteren.

## [explorer_difficulty] Difficulty
De network difficulty die bij het waargenomen block hoort.

Difficulty kan meerdere blocks onveranderd blijven. Het dashboard herhaalt of draagt de waarde door zodat iedere rij op zichzelf begrijpelijk blijft.

## [explorer_extracted_by] Extracted By
De worker of het adres waaraan het block wordt toegekend.

Bij worker-direct mining komt dit normaal overeen met de beloningsbestemming die in de coinbase-transactie is gecodeerd. Certified-pool mode kan bewust het gecertificeerde pooladres gebruiken.

## [section_events] Live events
Live events tonen recente operationele veranderingen terwijl ze gebeuren.

Voorbeelden zijn nieuwe templates, geleverd werk, directe submits, throttling, stale werk, geaccepteerde blocks, queue-activiteit en betekenisvolle disconnects. De lijst is bedoeld voor observatie, niet als volledig auditlog.

## [events_time] time
De browserlokale tijd waarop de gebeurtenis plaatsvond.

CC-MINE-logs behouden een leesbare servertimestamp samen met Unix time. Zo blijven de bestanden menselijk leesbaar terwijl universele lokale-tijdweergave mogelijk is.

## [events_type] type
De eventcategorie groepeert vergelijkbare activiteit.

Typische types zijn `work-sent`, `direct`, `throttled`, `stale`, `achievement`, `new template` en `disconnect`. De categorie maakt een drukke eventstream gemakkelijker te scannen.

## [events_event] event
Een korte beschrijving van wat er gebeurde.

Dit veld kan een blockheight, queue reason, worker, timeout of classificatie bevatten. Gebruik voor gedetailleerde forensische analyse de gestructureerde logs en de job id die CC-MINE in zijn coinbase-tekst opneemt.

---

Begrijpen hoe een systeem werkt is belangrijker dan het bezit van een token dat dat systeem gebruikt.

Proof of Work maakt rekeninspanning onafhankelijk verifieerbaar. Open source maakt de regels controleerbaar. Community-operatie maakt verantwoordelijkheid zichtbaar.

Kennis is de eerste investering.
