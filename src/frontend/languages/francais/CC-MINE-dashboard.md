# Manuel du tableau de bord CC-MINE

Bienvenue dans CC-MINE. Ce tableau de bord vous permet d'observer un routeur de minage de cryptomonnaie en direct pendant son fonctionnement. Chaque valeur représente une activité réelle entre les mineurs, CC-MINE et le nœud blockchain.

Il n'est pas nécessaire de posséder de cryptomonnaie pour utiliser ce manuel. La compréhension doit venir en premier.

## [ui_language] Langue
Choisissez la langue utilisée pour les libellés du tableau de bord et les explications.

Le fichier anglais est la source canonique. Une traduction conserve les mêmes balises techniques entre crochets et ne traduit que le titre et le texte. Cela permet aux communautés de maintenir leur propre langue sans modifier le code du tableau de bord.

## [ui_sections] Sections
Utilisez ce menu pour accéder directement à l'une des sections en direct du tableau de bord.

Chaque section présente une partie différente du processus de minage : le logiciel lui-même, le bloc actif, les workers connectés, les résumés récents, les blocs trouvés et les événements opérationnels.

## [ui_manual_help] Manuel / aide du tableau de bord
Le tableau de bord est son propre manuel interactif. Cliquez sur un titre ou un libellé de colonne souligné pour ouvrir l'explication qui lui correspond.

## [ui_click_for_help] Cliquer pour une explication
Ce libellé est interactif. Cliquez dessus pour apprendre ce que signifie la valeur, pourquoi elle existe et ce qu'un opérateur doit normalement s'attendre à voir.

## [instructions_miners] Instructions pour les mineurs
Connectez votre mineur à `stratum+tcp://{{stratumHost}}:{{stratumPort}}`.

Utilisez votre adresse de paiement comme nom de worker. CC-MINE utilise cette adresse pour créer la sortie de récompense du bloc lorsque le minage worker-direct est actif. L'algorithme de minage est `{{miningAlgorithm}}`.

Certains mineurs acceptent une difficulty dans le mot de passe, par exemple `d=0.01`. Laissez ce champ vide sauf si l'opérateur vous a demandé d'utiliser une valeur précise. CC-MINE peut mémoriser une difficulty de départ adaptée pour les workers qui reviennent.

Un mineur connecté peut avoir besoin d'un certain temps avant que son premier submit apparaisse. Recevoir du travail signifie déjà que le mineur a rejoint le pool et peut commencer à chercher.

## [section_overall] Résumé général
Cette section est le panneau de contrôle de CC-MINE. Elle réunit les informations les plus importantes sur le logiciel en cours d'exécution, la configuration du pool, le travail soumis, l'activité de la file d'attente et les connexions.

Un visiteur peut l'utiliser pour comprendre si le pool est vivant. Un opérateur peut l'utiliser pour repérer un comportement inhabituel avant d'inspecter les sections plus détaillées ci-dessous.

## [overall_monitor] Monitor
Le monitor est le front-end de CC-MINE. C'est la page que vous êtes en train de regarder. Il observe les logs et les informations d'état, mais ne participe pas au minage et ne décide pas si un bloc est valide.

Cette ligne indique la version du logiciel monitor et son uptime. L'uptime recommence lorsque le monitor est redémarré, par exemple après une maintenance ou une mise à jour.

Le code source devrait être disponible dans la bibliothèque logicielle de CommunityCoins :

`https://git.communitycoins.org/Communitycoins.Rooty/CC-MINE`

L'open source permet aux opérateurs, aux mineurs et aux visiteurs d'examiner comment le tableau de bord arrive à ses conclusions.

## [overall_cc_mine] CC-MINE
CC-MINE est le serveur Stratum entre les mineurs et le nœud de cryptomonnaie. Il donne aux mineurs le travail de bloc actuel, reçoit leurs submits et transmet les candidats de bloc utiles à Core.

Cette ligne identifie la coin active et l'adresse Stratum publique :

`coin={{coin}} url=stratum+tcp://{{stratumHost}}:{{stratumPort}}`

Un mineur se connecte à cette URL ; les visiteurs ordinaires du site web ne le font pas.

## [overall_config] Configuration
Cette ligne affiche une petite sélection de paramètres qui déterminent le comportement du pool.

`poolTarget` est la share difficulty minimale normalement attribuée aux mineurs. En `mode=auto`, CC-MINE la déduit de la network difficulty actuelle au moyen de `autoFraction`. `targetBlockSeconds` est l'intervalle de bloc visé par le protocole de la coin.

Un mineur hashe à répétition les données du bloc actuel avec une nonce qui change. Chaque résultat est comparé à une target. La difficulty est une manière pratique d'exprimer à quel point un résultat suffisamment bon doit être rare : une difficulty plus élevée signifie qu'il faut s'attendre à davantage d'essais avant qu'un seul réussisse.

La share difficulty contrôle la fréquence à laquelle un mineur signale à CC-MINE un travail intermédiaire utile. La network difficulty détermine si un résultat est un vrai bloc de blockchain. Modifier la share difficulty ne modifie pas la chance sous-jacente du mineur de trouver un bloc.

## [overall_periodic] Périodique
CC-MINE envoie périodiquement du travail frais à partir de son blocktemplate mis en cache. Cela agit comme un heartbeat et aide les mineurs à rester synchronisés même lorsqu'aucun nouveau bloc n'est apparu depuis un certain temps.

Le travail périodique ne demande pas, à lui seul, un nouveau blocktemplate à Core et n'implique pas que le travail valide précédent doive être abandonné.

## [overall_reconnect] Reconnect
Ce mécanisme de sécurité optionnel peut fermer une connexion silencieuse après le timeout affiché.

Il est uniquement destiné aux workers qui soumettaient régulièrement auparavant puis se sont arrêtés de manière inattendue. Fermer la connexion permet au mineur d'établir une session Stratum propre. Ce n'est ni une punition ni un worker ban.

Si cette fonction est désactivée, CC-MINE garde simplement la connexion ouverte et continue d'envoyer du travail périodique.

## [overall_core_throttle] Core throttle
Chaque submit valide d'un mineur pourrait être reconstruit et envoyé au nœud blockchain. Un mineur très rapide peut cependant produire beaucoup plus de candidats que Core ne devrait en examiner immédiatement.

Core throttle limite les appels directs à `submitblock`. Le travail qui arrive trop tôt est accepté par CC-MINE et placé dans la throttle queue au lieu d'être jeté.

`min` est l'intervalle minimal entre les soumissions directes à Core. `acceptedCooldown` est la période de pacing après qu'un worker a trouvé un bloc accepté. Elle aide le pool à respecter le rythme de bloc prévu par la coin tout en conservant les candidats ultérieurs.

## [overall_achievements] Achievements
Les achievements sont des blocs blockchain crédités aux workers vus par cette instance CC-MINE.

Un bloc peut être trouvé par une soumission directe à Core ou récupéré plus tard depuis la throttle queue. Les totaux montrent donc de véritables résultats de minage réussis, pas de simples shares de pool.

Comme le minage est probabiliste, les achievements n'arrivent pas à intervalles parfaitement réguliers. Un petit mineur peut parfois avoir de la chance, tandis qu'un mineur puissant peut connaître une longue période sans bloc.

## [overall_submits] Submits
Un submit est le rapport d'un mineur indiquant qu'il a trouvé un travail atteignant la share difficulty attribuée.

`submits=` est le total. `direct+` a été envoyé directement à Core. `throttled+` a été accepté par CC-MINE mais différé pour protéger et pacer Core. `stale` était déjà obsolète et ne pouvait plus contribuer à la pointe actuelle de la blockchain.

Les trois premières classifications indiquent comment CC-MINE a traité initialement chaque submit valide. Le traitement ultérieur de la file est affiché séparément sous Flush et Throttle queue.

## [overall_flush] Flush
Flush montre ce qui s'est passé lorsque des candidats différés de la throttle queue ont ensuite été présentés à Core.

Un candidat flushed peut être accepté comme bloc, rejeté parce que son hash n'est pas assez fort pour la network difficulty, ou devenir stale parce qu'un autre bloc a changé la pointe de la chaîne en premier.

Ces compteurs décrivent une étape de traitement ultérieure. Ils ne doivent pas être ajoutés aux classifications initiales des submits, car le même travail a déjà été compté lorsqu'il est entré dans la file.

## [overall_throttle_queue] Throttle queue
La throttle queue stocke temporairement des candidats valides que CC-MINE a délibérément choisi de ne pas envoyer immédiatement à Core.

`added` compte les entrées placées dans la file. `stalePurged` compte les entrées supprimées après qu'un bloc externe ou plus récent a rendu leur previous hash obsolète. `cleared` compte les entrées supprimées lorsque l'état de la file est réinitialisé volontairement, par exemple après un bloc local accepté.

Une grande file peut être normale lorsqu'un mineur très puissant rejoint un réseau à faible difficulty. Une file qui continue de grandir sans être flushed ni purged mérite une investigation.

La file protège Core sans jeter chaque chance différée.

## [overall_connections] Connexions
Cette ligne résume l'activité des connexions Stratum observée par le monitor.

`connected` est le nombre de connexions actuellement considérées comme actives. `disconnects` compte les connexions fermées vues depuis le démarrage du monitor. `reconnects` compte les resets volontaires de connexion submit-silence.

Les mineurs peuvent ouvrir plusieurs connexions TCP ou se reconnecter automatiquement. Un disconnect n'est donc pas automatiquement une panne, surtout lorsque le worker redevient actif peu après.

## [overall_last_summary] Dernier résumé
CC-MINE écrit périodiquement un résumé statistique compact. Cette ligne affiche l'heure du résumé le plus récent avec certains indicateurs d'activité, comme le hashrate estimé et le plus grand intervalle entre submits.

L'horodatage est converti dans l'heure locale du navigateur. Un visiteur au Canada et un opérateur en Europe voient donc le même événement dans leur propre fuseau horaire.

Si cette ligne cesse de se mettre à jour alors que le reste du serveur devrait être actif, inspectez les processus monitor et CC-MINE.

## [section_round] Bloc actuel / round
Le minage se déroule en rounds. Un round commence lorsque CC-MINE reçoit un blocktemplate avec un previous-block hash particulier et se termine lorsque la pointe de la chaîne change.

Cette section montre le travail que les mineurs tentent actuellement, depuis combien de temps le round dure et ce que CC-MINE a fait des submits pendant ce round.

## [round_height] Height
Height est la position du bloc actuellement miné dans la blockchain.

Le bloc genesis se trouve au début ; chaque bloc accepté augmente la height de un. Lorsque ce nombre change, les mineurs doivent travailler sur un nouveau blocktemplate.

## [round_job] Job
Le job id est la courte référence de CC-MINE pour une portion précise de travail Stratum.

Il relie un submit de mineur à la coinbase exacte, au previous hash, à la block height et à la difficulty qui ont été émis. Le job id est également intégré dans le texte coinbase de CC-MINE, ce qui permet une comparaison forensique ultérieure avec la blockchain.

Un job appartient au worker et à la connexion pour lesquels il a été créé.

## [round_age] Age
Age indique depuis combien de temps le blocktemplate actuel est actif.

Un round jeune a commencé récemment. Un round ancien signifie qu'aucun bloc concurrent n'a modifié la pointe de la chaîne depuis un certain temps. Le minage reste probabiliste, donc un round peut être beaucoup plus court ou plus long que la cible du protocole sans que quelque chose soit cassé.

## [round_difficulty] Difficulty
Il s'agit de la network ou template difficulty rapportée par Core pour le bloc actuel.

La network difficulty définit la qualité qu'un hash doit avoir pour créer un vrai bloc blockchain. Elle est ajustée par le protocole de la coin, pas par CC-MINE.

Un mineur teste différentes nonces et produit des hashes. La plupart sont de simples échecs. Un hash qui franchit la network target peut devenir le prochain bloc, à condition qu'il soit basé sur la pointe actuelle de la chaîne.

La difficulty ne prédit pas quand le prochain bloc apparaîtra ; elle décrit la probabilité de succès de chaque tentative de hash.

## [round_oeru_mode] OERU mode
Oerushield est un mécanisme de certification optionnel spécifique à eGulden. Cette ligne n'est affichée que lorsque Oerushield est configuré pour la coin active.

`worker-direct` signifie que la récompense coinbase est attribuée directement à l'adresse du worker. `certified-pool` signifie que l'adresse de pool certifiée et les règles de preuve OERU déterminent la structure coinbase de ce bloc.

Oerushield est spécifique à une coin et ne fait pas partie du minage Stratum ordinaire des autres CommunityCoins.

## [round_round_submits] Round submits
Ces compteurs ne couvrent que les submits reçus pendant le round de bloc actuel.

Ils aident les opérateurs à distinguer les totaux à long terme de ce qui se passe sur le previous hash actuel. Lorsqu'un nouveau bloc commence, les compteurs du round recommencent.

Une augmentation soudaine signifie généralement qu'un mineur puissant a rejoint le pool ou que la share difficulty attribuée est basse pour ce worker.

## [round_throttle_queue] Throttle queue
C'est le nombre de candidats différés qui attendent actuellement pour le round actif.

Seuls les candidats basés sur le previous hash actuel peuvent rester utiles. Lorsque la pointe de la chaîne change, les anciennes entrées de file deviennent stale et sont purged.

La taille de la file est donc un état opérationnel temporaire, pas un backlog destiné à survivre indéfiniment.

## [round_flush_status] Flush status
Flush status indique si CC-MINE attend, présente activement des candidats différés à Core, ou n'a aucun travail utile en file disponible.

Le flushing commence normalement après le temps de pacing configuré. Cela empêche un worker à très haut hashrate de produire des blocs beaucoup plus vite que l'intervalle cible prévu par la coin simplement parce que la network difficulty est temporairement très basse.

## [round_round_flush] Round flush
Ces compteurs montrent le traitement de la throttle queue pendant le round actuel.

Ils séparent les candidats soumis à Core des classifications qui en résultent. Un flush submit est une tentative ; un flush accepté est un bloc. Sur un réseau normalement compétitif, la plupart des tentatives n'atteindront pas la network difficulty.

## [round_last_flush] Last flush
Ceci enregistre l'action la plus récente de la throttle queue pour le round actuel.

Cela aide un opérateur à voir si le travail différé progresse réellement. Une valeur récente est attendue lorsqu'une file est active ; une ancienne valeur avec une file qui grandit peut indiquer que le flush timing ou la communication avec Core demande de l'attention.

## [section_workers] Workers & achievements
Ce tableau montre les workers vus aujourd'hui, y compris les mineurs connectés qui n'ont pas encore produit de submit.

Un worker est normalement identifié par son adresse de paiement. Le tableau combine l'état de connexion actuel, la difficulty attribuée, les classifications de submit et les blocs crédités à cette adresse.

C'est une vue opérationnelle quotidienne, pas un registre de compte permanent.

## [workers_worker] worker
Le worker est l'identité du mineur présentée pendant l'autorisation Stratum. Dans CC-MINE, il s'agit normalement d'une adresse de paiement valide.

Le tableau de bord raccourcit la valeur visible pour garder le tableau lisible, mais CC-MINE conserve l'adresse complète pour l'ownership du job et la construction de la coinbase.

## [workers_status] status
Status résume l'état de connexion le plus récemment observé pour le worker.

`connected` signifie que CC-MINE a fourni du travail sur une session ouverte. `active` signifie généralement qu'une activité de submit récente a été observée. Un worker peut rester connecté longtemps avant de trouver sa première share.

Comme les mineurs peuvent se reconnecter rapidement, status est une observation plutôt qu'un jugement permanent sur l'appareil.

## [workers_last_seen] last seen
C'est le temps écoulé depuis que CC-MINE a observé pour la dernière fois une activité pertinente du worker, comme une autorisation, une livraison de travail ou un submit.

Pour un mineur à faible hashrate, un long intervalle sans submit peut être normal. Le worker peut continuer à miner du travail valide même si aucune share n'a récemment franchi la target attribuée.

## [workers_diff] diff
C'est la share difficulty interne attribuée au worker.

La share difficulty détermine à quelle fréquence le mineur est censé rapporter du travail qualifiant à CC-MINE. Elle est distincte de la network difficulty et ne change pas la probabilité que le mineur trouve un vrai bloc.

CC-MINE peut mémoriser une difficulty de départ sûre et spécifique au worker à travers les reconnects. Certains firmwares scrypt utilisent une wire scale différente, tandis que CC-MINE garde ses calculs internes dans une échelle cohérente.

## [workers_submits] submits=
C'est le nombre total de submits valides observés pour le worker aujourd'hui.

Il est égal aux classifications initiales affichées dans `direct+`, `throttled+` et `stale`. La queue resolution se produit plus tard et est affichée séparément sous `flushed`.

Un nombre élevé de submits n'est pas la même chose qu'un nombre élevé de blocs. Les shares prouvent surtout que le mineur travaille et communique.

## [workers_direct] direct+
Ces submits ont été reconstruits et envoyés directement à Core.

Core décide ensuite si le candidat est un vrai bloc, un résultat high-hash qui n'atteint pas la network difficulty, stale, duplicate ou invalide d'une autre manière.

La soumission directe est rate-limited pour protéger le nœud et pour pacer les blocs acceptés après qu'un worker vient d'en trouver un.

## [workers_throttled] throttled+
Ces submits valides ont été acceptés par CC-MINE mais pas envoyés immédiatement à Core.

Ils ont été placés dans la throttle queue parce qu'une autre soumission directe était trop récente ou parce que le même worker se trouvait encore dans sa période accepted-block cooldown.

Le throttling n'est pas un rejet. C'est un traitement différé conçu pour protéger Core et préserver le travail utile.

## [workers_stale] stale
Un submit stale est basé sur un travail qui n'est plus actuel.

Cela arrive généralement parce qu'un autre bloc a changé la pointe de la chaîne avant que le résultat du mineur n'arrive. Le submit a pu être parfaitement valide pour l'ancien round, mais il ne peut plus étendre la blockchain que Core considère maintenant comme actuelle.

Le travail stale est jeté plutôt que mis en file. Une petite quantité est normale autour des transitions de blocs ; un taux stale durablement élevé peut indiquer une latence, un traitement d'anciens jobs ou un problème de synchronisation.

## [workers_flushed] flushed
Ce compteur indique les éléments précédemment throttled qui ont ensuite quitté la file différée.

Certains ont été présentés à Core. D'autres sont devenus obsolètes lorsqu'un nouveau bloc a changé le previous hash ou lorsque la file a été cleared après un bloc accepté.

Comme ces éléments ont déjà été comptés sous `throttled+`, `flushed` est une métrique de queue resolution et n'est pas ajoutée à `submits=`.

## [workers_blocks_found] blocks found
Ce sont les blocs blockchain acceptés et crédités au worker.

Le compteur combine les découvertes directes et les blocs récupérés via throttleFlush. Les informations de coinbase et de job fournissent une preuve indépendante du job de worker qui a produit le bloc.

La chance du minage varie. Les blocs trouvés doivent être évalués sur de longues périodes, et non comme une garantie basée sur un court échantillon de hashrate.

## [workers_last] last classification
C'est la classification opérationnelle la plus récente enregistrée pour le worker.

Les valeurs typiques comprennent `direct`, `throttled`, `stale`, `flushed`, `work-sent` et `authorized`. Elle répond à la question simple : qu'est-ce que CC-MINE a le plus récemment observé ou fait pour ce worker ?

## [section_summary] Résumés de 5 minutes
Ces lignes condensent l'activité en intervalles réguliers afin qu'un opérateur puisse reconnaître des tendances sans lire les logs bruts.

Elles montrent le hashrate estimé, les classifications de submit, les blocs acceptés, l'activité de file et les écarts de timing. Le tableau quotidien est remis à zéro lorsque le monitor archive ses logs à minuit.

Un résumé est une estimation opérationnelle, pas une donnée de consensus blockchain.

## [summary_time] time
L'heure locale du navigateur à laquelle l'intervalle de résumé s'est terminé.

Les logs sous-jacents contiennent aussi un timestamp Unix absolu, ce qui permet au même événement d'être affiché correctement dans le fuseau horaire local de chaque visiteur.

## [summary_height] height
La template height active au moment du résumé.

Si plusieurs blocs ont été trouvés pendant l'intervalle, cette valeur représente la height actuelle au moment où le résumé a été écrit, pas nécessairement toutes les heights couvertes par cette ligne.

## [summary_mode] mode
Ceci montre le mode de paiement ou de certification actif au moment du résumé.

Pour les coins ordinaires, il s'agit normalement de `worker-direct`. Sur un pool eGulden avec Oerushield activé, il peut passer à `certified-pool` selon l'état de certification du parent block.

## [summary_elapsed] elapsed
La durée réelle représentée par la ligne de résumé.

Elle est normalement proche de cinq minutes, mais un démarrage de processus, un redémarrage ou des retards de scheduling peuvent rendre un intervalle plus court ou plus long.

## [summary_mh_s] MH/s
C'est un hashrate nominal estimé, dérivé de la share difficulty soumise pendant l'intervalle.

Il est utile pour observer des tendances, mais ce n'est pas une mesure matérielle directe. Les intervalles courts, la chance et les variations de share difficulty peuvent le faire différer de l'affichage propre du mineur.

Le hashrate décrit des tentatives par seconde, pas des blocs garantis par seconde.

## [summary_submits] submits
Le nombre total de submits valides reçus pendant l'intervalle.

Il doit correspondre aux classifications initiales direct, throttled et stale de l'intervalle. Il est séparé des résultats de queue flush ultérieurs.

## [summary_direct] direct
Le nombre de submits envoyés directement à Core pendant l'intervalle.

Un submit direct est une tentative de faire évaluer par Core un candidat de bloc reconstruit. La plupart des submits directs ne deviennent pas des blocs, sauf si la share difficulty du worker est égale ou supérieure à la network difficulty.

## [summary_throttled] throttled
Le nombre de submits valides différés dans la throttle queue pendant l'intervalle.

Un nombre élevé peut être entièrement normal lorsqu'un rig puissant mine une coin à faible difficulty. La file existe pour que ces submits ne submergent pas Core.

## [summary_stale] stale
Le nombre de submits identifiés comme obsolètes pendant l'intervalle.

Le travail stale n'est pas envoyé à Core et n'est pas conservé pour plus tard. Il enregistre la course inévitable entre les mineurs, les réseaux et les nouveaux blocktemplates.

## [summary_acccd] accCD
Accepted-block cooldown compte les submits throttled parce que le même worker a récemment trouvé un bloc accepté.

C'est le mécanisme de block-pacing du pool. Il permet à la blockchain de suivre son intervalle cible prévu même lorsqu'un mineur est beaucoup plus puissant que ne l'exige la network difficulty actuelle.

Le nouveau travail sur le previous hash courant est mis en file pendant le cooldown ; l'ancien travail sur le previous hash déjà accepté est stale et jeté.

## [summary_corecd] coreCD
Core-submit cooldown compte les submits throttled parce qu'un autre candidat a été envoyé à Core trop récemment.

C'est une protection à court terme du nœud. Elle empêche les rafales d'appels `submitblock` répétés tout en permettant aux candidats différés de rester disponibles dans la throttle queue.

## [summary_accepted] accepted
Le nombre de blocs acceptés par Core pendant l'intervalle.

L'acceptation signifie que le nœud a considéré le bloc reconstruit comme valide pour sa pointe de chaîne actuelle. Le bloc peut encore avoir besoin de confirmations supplémentaires avant d'être considéré comme profondément confirmé.

## [summary_flushblocks] flushBlocks
Le nombre de blocs acceptés récupérés depuis throttleFlush pendant l'intervalle.

Ces blocs démontrent pourquoi le travail différé est conservé : un candidat retenu volontairement peut encore devenir le bloc gagnant lorsque son temps de pacing arrive.

## [summary_queue] queue
Ceci résume la taille ou l'activité de la throttle queue à la fin de l'intervalle.

Comparez-le avec les submits throttled, l'activité de flush et les stale purges pour comprendre si la file grandit, est traitée ou est invalidée par des blocs externes.

## [summary_maxgap] maxGap
C'est le plus grand écart observé entre des submits pendant l'intervalle.

Pour un worker rapide, un écart anormalement grand peut indiquer un mineur ou une connexion bloquée. Pour un petit worker, de longs écarts peuvent être statistiquement normaux parce que trouver une share est probabiliste.

## [summary_lastage] lastAge
Ceci enregistre l'âge du submit le plus récent lorsque le résumé a été écrit.

C'est principalement une valeur de diagnostic. Elle ne doit pas être interprétée comme la preuve qu'un mineur est déconnecté, car un mineur à faible hashrate peut continuer à travailler longtemps sans trouver de share qualifiante.

## [section_explorer] Compact explorer
Le compact explorer liste les blocs récemment observés et crédités par CC-MINE.

Il ne remplace pas un explorateur blockchain complet. Son rôle est de relier les événements du pool à la block height, à la difficulty et au worker qui a extrait le bloc.

## [explorer_block_height] Block Height
La blockchain height du bloc accepté.

La height fournit une position stable dans l'historique de la chaîne et permet à un opérateur de comparer l'entrée du tableau de bord avec Core ou un explorer externe.

## [explorer_age] Age
Le temps écoulé depuis que le bloc a été observé.

La valeur est calculée dans le navigateur du visiteur, de sorte que des visiteurs dans différents fuseaux horaires puissent interpréter l'événement de manière cohérente.

## [explorer_difficulty] Difficulty
La network difficulty associée au bloc observé.

La difficulty peut rester inchangée sur plusieurs blocs. Le tableau de bord répète ou reporte la valeur pour que chaque ligne reste compréhensible par elle-même.

## [explorer_extracted_by] Extracted By
Le worker ou l'adresse crédité pour l'extraction du bloc.

En worker-direct mining, cela correspond normalement à la destination de récompense encodée dans la transaction coinbase. Certified-pool mode peut utiliser volontairement l'adresse certifiée du pool.

## [section_events] Live events
Les live events montrent les changements opérationnels récents au moment où ils se produisent.

Les exemples incluent de nouveaux templates, du travail envoyé, des submits directs, le throttling, du travail stale, des blocs acceptés, l'activité de file et des disconnects significatifs. La liste est conçue pour l'observation, pas comme un audit log complet.

## [events_time] time
L'heure locale du navigateur à laquelle l'événement s'est produit.

Les logs CC-MINE conservent un horodatage serveur lisible avec l'heure Unix. Cela préserve des fichiers lisibles par l'humain tout en permettant un affichage universel en heure locale.

## [events_type] type
La catégorie d'événement regroupe les activités similaires.

Les types typiques incluent `work-sent`, `direct`, `throttled`, `stale`, `achievement`, `new template` et `disconnect`. La catégorie rend un flux d'événements chargé plus facile à parcourir.

## [events_event] event
Une courte description de ce qui s'est passé.

Ce champ peut inclure une block height, une queue reason, un worker, un timeout ou une classification. Pour une analyse forensique détaillée, utilisez les logs structurés et le job id intégré dans le texte coinbase de CC-MINE.

---

Comprendre le fonctionnement d'un système est plus important que posséder un token qui l'utilise.

Proof of Work rend l'effort de calcul vérifiable de manière indépendante. L'open source rend les règles inspectables. L'exploitation communautaire rend la responsabilité visible.

La connaissance est le premier investissement.
