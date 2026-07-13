# CC-MINE Dashboard-Handbuch

Willkommen bei CC-MINE. Dieses Dashboard lässt dich einem live arbeitenden Cryptocurrency-Mining-Router bei der Arbeit zusehen. Jeder Wert steht für echte Aktivität zwischen Minern, CC-MINE und dem Blockchain-Node.

Du musst keine Cryptocurrency besitzen, um dieses Handbuch zu nutzen. Verstehen sollte zuerst kommen.

## [ui_language] Sprache
Wähle die Sprache, die für Dashboard-Beschriftungen und Erklärungen verwendet wird.

Die englische Datei ist die kanonische Quelle. Eine Übersetzung behält dieselben technischen Tags in eckigen Klammern bei und übersetzt nur Titel und Text. So können Communities ihre eigene Sprache pflegen, ohne den Dashboard-Code zu ändern.

## [ui_sections] Abschnitte
Verwende dieses Menü, um direkt zu einem der Live-Dashboard-Abschnitte zu springen.

Jeder Abschnitt zeigt einen anderen Teil des Mining-Prozesses: die Software selbst, den aktiven Block, verbundene Worker, aktuelle Zusammenfassungen, gefundene Blocks und betriebliche Ereignisse.

## [ui_manual_help] Handbuch / Dashboard-Hilfe
Das Dashboard ist sein eigenes interaktives Handbuch. Klicke auf eine unterstrichene Überschrift oder Spaltenbezeichnung, um die dazugehörige Erklärung zu öffnen.

## [ui_click_for_help] Für Erklärung klicken
Dieses Label ist interaktiv. Klicke darauf, um zu erfahren, was der Wert bedeutet, warum er existiert und was ein Operator normalerweise erwarten sollte.

## [instructions_miners] Anweisungen für Miner
Verbinde deinen Miner mit `stratum+tcp://{{stratumHost}}:{{stratumPort}}`.

Verwende deine Auszahlungsadresse als Worker-Namen. CC-MINE nutzt diese Adresse, um den Block-Reward-Output zu erzeugen, wenn Worker-Direct-Mining aktiv ist. Der Mining-Algorithmus ist `{{miningAlgorithm}}`.

Einige Miner unterstützen eine Passwort-Difficulty wie `d=0.01`. Lass sie leer, sofern der Operator dich nicht gebeten hat, einen bestimmten Wert zu verwenden. CC-MINE kann sich für wiederkehrende Worker eine geeignete Start-Difficulty merken.

Ein verbundener Miner kann etwas Zeit benötigen, bevor sein erster Submit erscheint. Bereits der Empfang von Arbeit bedeutet, dass der Miner dem Pool beigetreten ist und mit der Suche beginnen kann.

## [section_overall] Gesamtübersicht
Dieser Abschnitt ist das Kontrollfeld von CC-MINE. Er bündelt die wichtigsten Informationen über die laufende Software, Pool-Konfiguration, eingereichte Arbeit, Queue-Aktivität und Verbindungen.

Ein Besucher kann damit erkennen, ob der Pool lebt. Ein Operator kann ungewöhnliches Verhalten bemerken, bevor er die detaillierteren Abschnitte darunter untersucht.

## [overall_monitor] Monitor
Der Monitor ist die Front-End-Ansicht von CC-MINE. Es ist die Seite, die du gerade ansiehst. Er beobachtet Log- und Zustandsinformationen, nimmt aber nicht am Mining teil und entscheidet nicht, ob ein Block gültig ist.

Diese Zeile zeigt die Softwareversion des Monitors und seine Uptime. Die Uptime beginnt erneut, wenn der Monitor neu gestartet wird, zum Beispiel nach Wartung oder einem Update.

Der Quellcode sollte in der CommunityCoins-Softwarebibliothek verfügbar sein:

`https://git.communitycoins.org/Communitycoins.Rooty/CC-MINE`

Open Source ermöglicht es Operatoren, Minern und Besuchern nachzuvollziehen, wie das Dashboard zu seinen Schlussfolgerungen kommt.

## [overall_cc_mine] CC-MINE
CC-MINE ist der Stratum-Server zwischen Minern und dem Cryptocurrency-Node. Er gibt Minern aktuelle Blockarbeit, empfängt ihre Submits und leitet brauchbare Blockkandidaten an Core weiter.

Diese Zeile identifiziert die aktive Coin und die öffentliche Stratum-Adresse:

`coin={{coin}} url=stratum+tcp://{{stratumHost}}:{{stratumPort}}`

Ein Miner verbindet sich mit dieser URL; normale Website-Besucher nicht.

## [overall_config] Konfiguration
Diese Zeile zeigt eine kleine Auswahl von Einstellungen, die bestimmen, wie sich der Pool verhält.

`poolTarget` ist die minimale Share-Difficulty, die Minern normalerweise zugewiesen wird. In `mode=auto` leitet CC-MINE diesen Wert mithilfe von `autoFraction` aus der aktuellen Network-Difficulty ab. `targetBlockSeconds` ist das vom Coin-Protokoll vorgesehene Blockintervall.

Ein Miner hasht wiederholt die aktuellen Blockdaten zusammen mit einer sich ändernden Nonce. Jedes Ergebnis wird mit einem Target verglichen. Difficulty ist eine praktische Art auszudrücken, wie selten ein ausreichend gutes Ergebnis sein muss: höhere Difficulty bedeutet, dass im Durchschnitt mehr Versuche nötig sind, bevor einer gelingt.

Share-Difficulty steuert, wie oft ein Miner nützliche Zwischenarbeit an CC-MINE meldet. Network-Difficulty bestimmt, ob ein Ergebnis ein echter Blockchain-Block ist. Eine Änderung der Share-Difficulty ändert nicht die zugrunde liegende Chance des Miners, einen Block zu finden.

## [overall_periodic] Periodisch
CC-MINE sendet regelmäßig frische Arbeit aus seinem gecachten Blocktemplate. Das wirkt wie ein Heartbeat und hilft Minern, synchron zu bleiben, auch wenn seit einiger Zeit kein neuer Block erschienen ist.

Periodische Arbeit fordert für sich allein kein neues Blocktemplate von Core an und bedeutet nicht, dass frühere gültige Arbeit aufgegeben werden muss.

## [overall_reconnect] Reconnect
Dieser optionale Sicherheitsmechanismus kann eine stumme Verbindung nach dem angezeigten Timeout schließen.

Er ist nur für Worker gedacht, die zuvor regelmäßig Submits geliefert haben und dann unerwartet verstummt sind. Das Schließen der Verbindung erlaubt dem Miner, eine saubere Stratum-Sitzung aufzubauen. Es ist keine Strafe und kein Worker-Ban.

Wenn die Funktion deaktiviert ist, hält CC-MINE die Verbindung einfach offen und sendet weiterhin periodische Arbeit.

## [overall_core_throttle] Core throttle
Jeder gültige Miner-Submit könnte rekonstruiert und an den Blockchain-Node gesendet werden. Ein sehr schneller Miner kann jedoch deutlich mehr Kandidaten erzeugen, als Core sofort untersuchen sollte.

Core throttle begrenzt direkte `submitblock`-Aufrufe. Arbeit, die zu schnell eintrifft, wird von CC-MINE akzeptiert und in die throttle queue gelegt, statt verworfen zu werden.

`min` ist das Mindestintervall zwischen direkten Core-Submissions. `acceptedCooldown` ist die Pacing-Periode, nachdem ein Worker einen akzeptierten Block gefunden hat. Sie hilft dem Pool, den vorgesehenen Blockrhythmus der Coin zu respektieren, während spätere Kandidaten erhalten bleiben.

## [overall_achievements] Achievements
Achievements sind Blockchain-Blocks, die Workern gutgeschrieben werden, die von dieser CC-MINE-Instanz gesehen wurden.

Ein Block kann durch einen direkten Core-Submit gefunden oder später aus der throttle queue zurückgewonnen werden. Die Summen zeigen daher echte erfolgreiche Mining-Ergebnisse, nicht gewöhnliche Pool-Shares.

Da Mining probabilistisch ist, erscheinen Achievements nicht in vollkommen regelmäßigen Abständen. Ein kleiner Miner kann gelegentlich Glück haben, während ein starker Miner eine lange Lücke erleben kann.

## [overall_submits] Submits
Ein Submit ist die Meldung eines Miners, dass er Arbeit gefunden hat, die die zugewiesene Share-Difficulty erfüllt.

`submits=` ist die Gesamtsumme. `direct+` wurde direkt an Core gesendet. `throttled+` wurde von CC-MINE akzeptiert, aber zurückgestellt, um Core zu schützen und zu pacen. `stale` war bereits veraltet und konnte nicht mehr zur aktuellen Blockchain-Spitze beitragen.

Die ersten drei Klassifikationen beschreiben, wie CC-MINE jeden gültigen Submit zunächst behandelt hat. Spätere Queue-Verarbeitung wird separat unter Flush und Throttle queue angezeigt.

## [overall_flush] Flush
Flush zeigt, was geschah, als zurückgestellte Kandidaten aus der throttle queue später Core vorgelegt wurden.

Ein geflushter Kandidat kann als Block akzeptiert werden, abgelehnt werden, weil sein Hash nicht stark genug für die Network-Difficulty ist, oder stale werden, weil ein anderer Block zuerst die Chain-Spitze geändert hat.

Diese Zähler beschreiben eine spätere Verarbeitungsstufe. Sie sollten nicht zu den ursprünglichen Submit-Klassifikationen addiert werden, weil dieselbe Arbeit bereits gezählt wurde, als sie in die Queue einging.

## [overall_throttle_queue] Throttle queue
Die throttle queue speichert vorübergehend gültige Kandidaten, die CC-MINE absichtlich nicht sofort an Core gesendet hat.

`added` zählt Einträge, die in die Queue gelegt wurden. `stalePurged` zählt Einträge, die entfernt wurden, nachdem ein externer oder neuerer Block ihren Previous Hash veraltet machte. `cleared` zählt Einträge, die entfernt wurden, wenn der Queue-Zustand bewusst zurückgesetzt wird, zum Beispiel nach einem lokal akzeptierten Block.

Eine große Queue kann normal sein, wenn ein sehr starker Miner einem Netzwerk mit niedriger Difficulty beitritt. Eine Queue, die weiter wächst, ohne geflusht oder gepurged zu werden, verdient Untersuchung.

Die Queue schützt Core, ohne jede verzögerte Chance wegzuwerfen.

## [overall_connections] Verbindungen
Diese Zeile fasst die Stratum-Verbindungsaktivität zusammen, die der Monitor beobachtet hat.

`connected` ist die Zahl der Verbindungen, die derzeit als aktiv gelten. `disconnects` zählt geschlossene Verbindungen seit dem Start des Monitors. `reconnects` zählt bewusste Submit-Silence-Verbindungsresets.

Miner können mehr als eine TCP-Verbindung öffnen oder sich automatisch neu verbinden. Ein Disconnect ist daher nicht automatisch ein Fehler, besonders wenn der Worker kurz darauf wieder aktiv erscheint.

## [overall_last_summary] Letzte Zusammenfassung
CC-MINE schreibt regelmäßig eine kompakte statistische Zusammenfassung. Diese Zeile zeigt die Zeit der jüngsten Zusammenfassung zusammen mit ausgewählten Aktivitätsindikatoren wie geschätzter Hashrate und der größten Submit-Lücke.

Der Zeitstempel wird in die lokale Zeit des Browsers umgerechnet. Ein Besucher in Kanada und ein Operator in Europa sehen dasselbe Ereignis daher in ihrer eigenen Zeitzone.

Wenn diese Zeile nicht mehr aktualisiert wird, obwohl der Rest des Servers aktiv sein sollte, überprüfe die Monitor- und CC-MINE-Prozesse.

## [section_round] Aktueller Block / Runde
Mining geschieht in Runden. Eine Runde beginnt, wenn CC-MINE ein Blocktemplate mit einem bestimmten Previous-Block-Hash erhält, und endet, wenn sich die Chain-Spitze ändert.

Dieser Abschnitt zeigt die Arbeit, an der Miner gerade arbeiten, wie lange die Runde bereits läuft und was CC-MINE während dieser Runde mit Submits gemacht hat.

## [round_height] Height
Height ist die Position des Blocks, der gerade in der Blockchain gemined wird.

Der Genesis-Block steht am Anfang; jeder akzeptierte Block erhöht die Height um eins. Wenn sich diese Zahl ändert, müssen Miner an einem neuen Blocktemplate arbeiten.

## [round_job] Job
Die Job-ID ist CC-MINEs kurze Referenz für ein bestimmtes Stück Stratum-Arbeit.

Sie verknüpft einen Miner-Submit mit der genauen Coinbase, dem Previous Hash, der Blockheight und der Difficulty, die ausgegeben wurden. Die Job-ID wird außerdem in den Coinbase-Text von CC-MINE eingebettet, was spätere forensische Vergleiche mit der Blockchain ermöglicht.

Ein Job gehört zu dem Worker und der Verbindung, für die er erstellt wurde.

## [round_age] Age
Age zeigt, wie lange das aktuelle Blocktemplate aktiv ist.

Eine junge Runde hat gerade erst begonnen. Eine alte Runde bedeutet, dass seit einiger Zeit kein konkurrierender Block die Chain-Spitze geändert hat. Mining bleibt probabilistisch, daher kann eine Runde viel kürzer oder länger als das Protokollziel sein, ohne dass etwas defekt ist.

## [round_difficulty] Difficulty
Dies ist die Network- oder Template-Difficulty, die Core für den aktuellen Block meldet.

Network-Difficulty definiert die Qualität, die ein Hash haben muss, um einen echten Blockchain-Block zu erzeugen. Sie wird vom Coin-Protokoll angepasst, nicht von CC-MINE.

Ein Miner testet verschiedene Nonces und erzeugt Hashes. Die meisten sind gewöhnliche Fehlschläge. Ein Hash, der das Network Target überschreitet, kann der nächste Block werden, sofern er auf der aktuellen Chain-Spitze basiert.

Difficulty sagt nicht voraus, wann der nächste Block erscheint; sie beschreibt die Erfolgswahrscheinlichkeit jedes einzelnen Hash-Versuchs.

## [round_oeru_mode] OERU mode
Oerushield ist ein optionaler eGulden-spezifischer Zertifizierungsmechanismus. Diese Zeile wird nur angezeigt, wenn Oerushield für die aktive Coin konfiguriert ist.

`worker-direct` bedeutet, dass die Coinbase-Belohnung direkt der Worker-Adresse zugewiesen wird. `certified-pool` bedeutet, dass die zertifizierte Pool-Adresse und die OERU-Proof-Regeln die Coinbase-Struktur für diesen Block bestimmen.

Oerushield ist coin-spezifisch und gehört nicht zum gewöhnlichen Stratum-Mining für andere CommunityCoins.

## [round_round_submits] Round submits
Diese Zähler erfassen nur Submits, die während der aktuellen Blockrunde eingegangen sind.

Sie helfen Operatoren, Langzeitsummen von dem zu unterscheiden, was gerade auf dem aktuellen Previous Hash passiert. Wenn ein neuer Block beginnt, starten die Rundenzähler erneut.

Ein plötzlicher Anstieg bedeutet meist, dass ein starker Miner beigetreten ist oder dass die zugewiesene Share-Difficulty für diesen Worker niedrig ist.

## [round_throttle_queue] Throttle queue
Dies ist die Zahl der zurückgestellten Kandidaten, die derzeit für die aktive Runde warten.

Nur Kandidaten, die auf dem aktuellen Previous Hash basieren, können nützlich bleiben. Wenn sich die Chain-Spitze ändert, werden alte Queue-Einträge stale und gepurged.

Die Queue-Größe ist daher temporärer Betriebszustand, kein Rückstand, der unbegrenzt bestehen bleiben sollte.

## [round_flush_status] Flush status
Flush status zeigt, ob CC-MINE wartet, aktiv zurückgestellte Kandidaten an Core übergibt oder keine nützliche Queue-Arbeit verfügbar hat.

Flushing beginnt normalerweise nach der konfigurierten Pacing-Zeit. Dadurch wird verhindert, dass ein High-Hashrate-Worker Blocks viel schneller produziert als das vorgesehene Zielintervall der Coin, nur weil die Network-Difficulty vorübergehend sehr niedrig ist.

## [round_round_flush] Round flush
Diese Zähler zeigen die Verarbeitung der throttle queue während der aktuellen Runde.

Sie trennen Kandidaten, die an Core gesendet wurden, von den daraus entstehenden Klassifikationen. Ein Flush-Submit ist ein Versuch; ein akzeptierter Flush ist ein Block. In einem normalerweise wettbewerbsfähigen Netzwerk werden die meisten Versuche die Network-Difficulty nicht erfüllen.

## [round_last_flush] Last flush
Dies zeichnet die jüngste throttle-queue-Aktion für die aktuelle Runde auf.

Es hilft einem Operator zu sehen, ob zurückgestellte Arbeit tatsächlich voranschreitet. Ein neuerer Wert ist zu erwarten, solange eine Queue aktiv ist; ein alter Wert bei wachsender Queue kann darauf hinweisen, dass Flush-Timing oder Core-Kommunikation Aufmerksamkeit benötigen.

## [section_workers] Workers & achievements
Diese Tabelle zeigt Worker, die heute gesehen wurden, einschließlich verbundener Miner, die noch keinen Submit erzeugt haben.

Ein Worker wird normalerweise durch seine Payout-Adresse identifiziert. Die Tabelle kombiniert aktuellen Verbindungszustand, zugewiesene Difficulty, Submit-Klassifikationen und Blocks, die dieser Adresse gutgeschrieben wurden.

Es ist eine tägliche Betriebsansicht, kein dauerhaftes Kontobuch.

## [workers_worker] worker
Der Worker ist die Miner-Identität, die während der Stratum-Autorisierung angegeben wird. In CC-MINE ist dies normalerweise eine gültige Payout-Adresse.

Das Dashboard kürzt den sichtbaren Wert, damit die Tabelle lesbar bleibt, aber CC-MINE behält die vollständige Adresse für Job-Ownership und Coinbase-Konstruktion.

## [workers_status] status
Status fasst den zuletzt beobachteten Verbindungszustand des Workers zusammen.

`connected` bedeutet, dass CC-MINE in einer offenen Sitzung Arbeit geliefert hat. `active` bedeutet im Allgemeinen, dass kürzlich Submit-Aktivität beobachtet wurde. Ein Worker kann lange verbunden sein, bevor er seinen ersten Share findet.

Da Miner sich schnell neu verbinden können, ist Status eine Beobachtung und kein dauerhaftes Urteil über das Gerät.

## [workers_last_seen] last seen
Dies ist die Zeit, seit CC-MINE zuletzt relevante Aktivität des Workers beobachtet hat, etwa Autorisierung, Arbeitsausgabe oder einen Submit.

Für einen Miner mit niedriger Hashrate kann eine lange Submit-Lücke normal sein. Der Worker kann weiterhin gültige Arbeit minen, auch wenn kürzlich kein Share das zugewiesene Target überschritten hat.

## [workers_diff] diff
Dies ist die interne Share-Difficulty, die dem Worker zugewiesen wurde.

Share-Difficulty bestimmt, wie häufig der Miner voraussichtlich qualifizierende Arbeit an CC-MINE meldet. Sie ist von Network-Difficulty getrennt und ändert nicht die Wahrscheinlichkeit, dass der Miner einen echten Block findet.

CC-MINE kann sich über Reconnects hinweg eine sichere worker-spezifische Start-Difficulty merken. Manche Scrypt-Firmware verwendet eine andere Wire Scale, während CC-MINE seine internen Berechnungen in einer einheitlichen Skala hält.

## [workers_submits] submits=
Dies ist die Gesamtzahl gültiger Submits, die heute für den Worker beobachtet wurden.

Sie entspricht den ursprünglichen Klassifikationen, die in `direct+`, `throttled+` und `stale` angezeigt werden. Queue Resolution geschieht später und wird separat unter `flushed` dargestellt.

Eine hohe Submit-Zahl ist nicht dasselbe wie eine hohe Block-Zahl. Shares beweisen hauptsächlich, dass der Miner arbeitet und kommuniziert.

## [workers_direct] direct+
Diese Submits wurden rekonstruiert und direkt an Core gesendet.

Core entscheidet anschließend, ob der Kandidat ein echter Block ist, ein High-Hash-Ergebnis, das die Network-Difficulty nicht erfüllt, stale, duplicate oder auf andere Weise ungültig.

Direkte Submission wird rate-limited, um den Node zu schützen und akzeptierte Blocks zu pacen, nachdem ein Worker gerade einen gefunden hat.

## [workers_throttled] throttled+
Diese gültigen Submits wurden von CC-MINE akzeptiert, aber nicht sofort an Core gesendet.

Sie wurden in die throttle queue gelegt, weil eine andere direkte Submission zu kurz zuvor erfolgt war oder weil derselbe Worker noch innerhalb seiner accepted-block cooldown-Periode lag.

Throttling ist keine Ablehnung. Es ist eine verzögerte Behandlung, die Core schützt und nützliche Arbeit erhält.

## [workers_stale] stale
Ein stale Submit basiert auf Arbeit, die nicht mehr aktuell ist.

Das geschieht meist, weil ein anderer Block die Chain-Spitze geändert hat, bevor das Ergebnis des Miners eintraf. Der Submit kann für die alte Runde vollkommen gültig gewesen sein, kann aber die Blockchain, die Core jetzt als aktuell betrachtet, nicht mehr verlängern.

Stale Arbeit wird verworfen statt in die Queue gelegt. Eine kleine Menge ist rund um Blockübergänge normal; eine dauerhaft hohe Stale-Rate kann auf Latenz, Verarbeitung alter Jobs oder Synchronisationsprobleme hinweisen.

## [workers_flushed] flushed
Dies zählt zuvor gethrottelte Queue-Einträge, die später die zurückgestellte Queue verlassen haben.

Einige wurden Core vorgelegt. Andere wurden überflüssig, als ein neuer Block den Previous Hash änderte oder als die Queue nach einem akzeptierten Block geleert wurde.

Da diese Einträge bereits unter `throttled+` gezählt wurden, ist `flushed` eine Queue-Resolution-Metrik und wird nicht zu `submits=` addiert.

## [workers_blocks_found] blocks found
Dies sind akzeptierte Blockchain-Blocks, die dem Worker gutgeschrieben wurden.

Die Zählung kombiniert direkte Entdeckungen und Blocks, die über throttleFlush zurückgewonnen wurden. Coinbase- und Job-Informationen liefern unabhängige Belege dafür, welcher Worker-Job den Block erzeugt hat.

Mining-Glück schwankt. Gefundene Blocks sollten über längere Zeiträume bewertet werden, nicht als Garantie auf Basis einer kurzen Hashrate-Stichprobe.

## [workers_last] last classification
Dies ist die jüngste betriebliche Klassifikation, die für den Worker aufgezeichnet wurde.

Typische Werte sind `direct`, `throttled`, `stale`, `flushed`, `work-sent` und `authorized`. Sie beantwortet die einfache Frage: Was hat CC-MINE zuletzt für diesen Worker beobachtet oder getan?

## [section_summary] 5-Minuten-Zusammenfassungen
Diese Zeilen verdichten Aktivität in regelmäßige Intervalle, damit ein Operator Trends erkennen kann, ohne Rohlogs zu lesen.

Sie zeigen geschätzte Hashrate, Submit-Klassifikationen, akzeptierte Blocks, Queue-Aktivität und Timing-Lücken. Die Tagestabelle wird zurückgesetzt, wenn der Monitor seine Logs um Mitternacht archiviert.

Eine Zusammenfassung ist eine betriebliche Schätzung, keine Blockchain-Konsensusdaten.

## [summary_time] time
Die browser-lokale Zeit, zu der das Zusammenfassungsintervall endete.

Die zugrunde liegenden Logs enthalten außerdem einen absoluten Unix-Zeitstempel, sodass dasselbe Ereignis in jeder lokalen Zeitzone eines Besuchers korrekt angezeigt werden kann.

## [summary_height] height
Die aktive Template-Height zum Zeitpunkt der Zusammenfassung.

Wenn während des Intervalls mehrere Blocks gefunden wurden, steht dieser Wert für die Height, die aktuell war, als die Zusammenfassung geschrieben wurde, nicht notwendigerweise für jede Height, die von dieser Zeile abgedeckt wird.

## [summary_mode] mode
Dies zeigt den aktiven Payout- oder Zertifizierungsmodus zum Zeitpunkt der Zusammenfassung.

Für gewöhnliche Coins ist dies normalerweise `worker-direct`. Auf einem Oerushield-aktivierten eGulden-Pool kann es je nach Zertifizierungszustand des Parent Blocks zu `certified-pool` wechseln.

## [summary_elapsed] elapsed
Die tatsächliche Dauer, die durch die Zusammenfassungszeile dargestellt wird.

Sie liegt normalerweise nahe bei fünf Minuten, aber Prozessstart, Neustart oder Scheduling-Verzögerungen können ein Intervall kürzer oder länger machen.

## [summary_mh_s] MH/s
Dies ist eine geschätzte nominale Hashrate, abgeleitet aus der eingereichten Share-Difficulty während des Intervalls.

Sie ist nützlich, um Trends zu erkennen, aber sie ist keine direkte Hardwaremessung. Kurze Intervalle, Glück und wechselnde Share-Difficulty können dazu führen, dass sie von der Anzeige des Miners abweicht.

Hashrate beschreibt Versuche pro Sekunde, nicht garantierte Blocks pro Sekunde.

## [summary_submits] submits
Die Gesamtzahl gültiger Submits, die während des Intervalls empfangen wurden.

Dies sollte den direkten, gethrottelten und stale ursprünglichen Klassifikationen des Intervalls entsprechen. Es ist getrennt von späteren Queue-Flush-Ergebnissen.

## [summary_direct] direct
Die Zahl der Submits, die während des Intervalls direkt an Core gesendet wurden.

Ein direkter Submit ist der Versuch, Core einen rekonstruierten Blockkandidaten bewerten zu lassen. Die meisten direkten Submits werden voraussichtlich keine Blocks, sofern die Share-Difficulty des Workers nicht auf oder über Network-Difficulty liegt.

## [summary_throttled] throttled
Die Zahl gültiger Submits, die während des Intervalls in die throttle queue zurückgestellt wurden.

Eine hohe Zahl kann völlig normal sein, wenn ein leistungsstarkes Rig eine Low-Difficulty-Coin mined. Die Queue existiert, damit diese Submits Core nicht überfluten.

## [summary_stale] stale
Die Zahl der Submits, die während des Intervalls als veraltet erkannt wurden.

Stale Arbeit wird nicht an Core gesendet und nicht für spätere Nutzung gespeichert. Sie dokumentiert das unvermeidliche Rennen zwischen Minern, Netzwerken und neuen Blocktemplates.

## [summary_acccd] accCD
Accepted-block cooldown zählt Submits, die gethrottelt wurden, weil derselbe Worker kürzlich einen akzeptierten Block gefunden hat.

Dies ist der Block-Pacing-Mechanismus des Pools. Er erlaubt der Blockchain, ihrem vorgesehenen Zielintervall zu folgen, selbst wenn ein einzelner Miner deutlich stärker ist, als die aktuelle Network-Difficulty erfordert.

Neue Arbeit auf dem aktuellen Previous Hash wird während des Cooldowns in die Queue gelegt; alte Arbeit auf dem bereits akzeptierten Previous Hash ist stale und wird verworfen.

## [summary_corecd] coreCD
Core-submit cooldown zählt Submits, die gethrottelt wurden, weil ein anderer Kandidat zu kurz zuvor an Core gesendet wurde.

Dies ist kurzfristiger Node-Schutz. Er verhindert Bursts wiederholter `submitblock`-Aufrufe, während zurückgestellte Kandidaten in der throttle queue verfügbar bleiben können.

## [summary_accepted] accepted
Die Zahl der Blocks, die während des Intervalls von Core akzeptiert wurden.

Akzeptanz bedeutet, dass der Node den rekonstruierten Block für seine aktuelle Chain-Spitze als gültig ansah. Der Block kann noch zusätzliche Bestätigungen benötigen, bevor er als tief bestätigt gilt.

## [summary_flushblocks] flushBlocks
Die Zahl akzeptierter Blocks, die während des Intervalls aus throttleFlush zurückgewonnen wurden.

Diese Blocks zeigen, warum zurückgestellte Arbeit erhalten bleibt: Ein Kandidat, der absichtlich zurückgehalten wurde, kann noch immer der gewinnende Block werden, wenn seine Pacing-Zeit eintrifft.

## [summary_queue] queue
Dies fasst Größe oder Aktivität der throttle queue am Ende des Intervalls zusammen.

Vergleiche dies mit gethrottelten Submits, Flush-Aktivität und Stale-Purges, um zu verstehen, ob die Queue wächst, verarbeitet wird oder durch externe Blocks ungültig wird.

## [summary_maxgap] maxGap
Dies ist die größte beobachtete Lücke zwischen Submits während des Intervalls.

Für einen schnellen Worker kann eine unerwartet große Lücke auf einen hängenden Miner oder eine Verbindungsstörung hinweisen. Für einen kleinen Worker können lange Lücken statistisch normal sein, weil das Finden eines Shares probabilistisch ist.

## [summary_lastage] lastAge
Dies zeichnet auf, wie alt der jüngste Submit war, als die Zusammenfassung geschrieben wurde.

Es ist hauptsächlich ein Diagnosewert. Er sollte nicht als Beweis interpretiert werden, dass ein Miner getrennt ist, weil ein Low-Hashrate-Miner lange weiterarbeiten kann, ohne einen qualifizierenden Share zu finden.

## [section_explorer] Compact explorer
Der Compact explorer listet kürzlich beobachtete Blocks auf, die CC-MINE gutgeschrieben hat.

Er ist kein Ersatz für einen vollständigen Blockchain-Explorer. Sein Zweck ist es, Pool-Ereignisse mit Blockheight, Difficulty und dem Worker zu verbinden, der den Block extrahiert hat.

## [explorer_block_height] Block Height
Die Blockchain-Height des akzeptierten Blocks.

Height bietet eine stabile Position in der Chain-History und ermöglicht einem Operator, den Dashboard-Eintrag mit Core oder einem externen Explorer zu vergleichen.

## [explorer_age] Age
Wie viel Zeit vergangen ist, seit der Block beobachtet wurde.

Der Wert wird im Browser des Betrachters berechnet, sodass Besucher in verschiedenen Zeitzonen das Ereignis trotzdem konsistent interpretieren können.

## [explorer_difficulty] Difficulty
Die Network-Difficulty, die mit dem beobachteten Block verbunden ist.

Difficulty kann über mehrere Blocks unverändert bleiben. Das Dashboard wiederholt oder trägt den Wert fort, damit jede Zeile für sich verständlich bleibt.

## [explorer_extracted_by] Extracted By
Der Worker oder die Adresse, dem oder der das Extrahieren des Blocks gutgeschrieben wird.

Bei Worker-Direct-Mining entspricht dies normalerweise dem Reward-Ziel, das in der Coinbase-Transaktion codiert ist. Certified-pool mode kann absichtlich die zertifizierte Pool-Adresse verwenden.

## [section_events] Live events
Live events zeigen aktuelle betriebliche Änderungen, während sie geschehen.

Beispiele sind neue Templates, gesendete Arbeit, direkte Submits, Throttling, stale Arbeit, akzeptierte Blocks, Queue-Aktivität und bedeutsame Disconnects. Die Liste ist zur Beobachtung gedacht, nicht als vollständiges Auditlog.

## [events_time] time
Die browser-lokale Zeit, zu der das Ereignis auftrat.

CC-MINE-Logs behalten einen lesbaren Server-Zeitstempel zusammen mit Unix time. Dadurch bleiben die Dateien für Menschen lesbar, während eine universelle lokale Zeitanzeige möglich ist.

## [events_type] type
Die Ereigniskategorie gruppiert ähnliche Aktivität.

Typische Typen sind `work-sent`, `direct`, `throttled`, `stale`, `achievement`, `new template` und `disconnect`. Die Kategorie macht einen geschäftigen Eventstream leichter überblickbar.

## [events_event] event
Eine kurze Beschreibung dessen, was passiert ist.

Dieses Feld kann eine Blockheight, einen Queue Reason, Worker, Timeout oder eine Klassifikation enthalten. Für detaillierte forensische Analyse nutze die strukturierten Logs und die Job-ID, die CC-MINE in seinen Coinbase-Text einbettet.

---

Zu verstehen, wie ein System funktioniert, ist wichtiger als einen Token zu besitzen, der es nutzt.

Proof of Work macht Rechenaufwand unabhängig verifizierbar. Open Source macht die Regeln überprüfbar. Community-Betrieb macht Verantwortung sichtbar.

Wissen ist die erste Investition.
