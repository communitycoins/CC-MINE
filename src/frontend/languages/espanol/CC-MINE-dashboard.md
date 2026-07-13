# Manual del panel CC-MINE

Bienvenido a CC-MINE. Este panel permite observar un router de minería de criptomoneda en vivo mientras está trabajando. Cada valor representa actividad real entre los mineros, CC-MINE y el nodo de la blockchain.

No necesitas poseer criptomoneda para usar este manual. La comprensión debe venir primero.

## [ui_language] Idioma
Elige el idioma utilizado por las etiquetas del panel y las explicaciones.

El archivo inglés es la fuente canónica. Una traducción conserva las mismas etiquetas técnicas entre corchetes y traduce solo el título y el texto. Esto permite a las comunidades mantener su propio idioma sin cambiar el código del panel.

## [ui_sections] Secciones
Usa este menú para saltar directamente a una de las secciones en vivo del panel.

Cada sección presenta una parte diferente del proceso de minería: el software en sí, el bloque activo, los workers conectados, los resúmenes recientes, los bloques encontrados y los eventos operativos.

## [ui_manual_help] Manual / ayuda del panel
El panel es su propio manual interactivo. Haz clic en un encabezado o etiqueta de columna subrayada para abrir la explicación correspondiente.

## [ui_click_for_help] Haz clic para una explicación
Esta etiqueta es interactiva. Haz clic en ella para aprender qué significa el valor, por qué existe y qué debería esperar normalmente un operador.

## [instructions_miners] Instrucciones para mineros
Conecta tu minero a `stratum+tcp://{{stratumHost}}:{{stratumPort}}`.

Usa tu dirección de pago como nombre de worker. CC-MINE usa esa dirección para crear la salida de recompensa del bloque cuando worker-direct mining está activo. El algoritmo de minería es `{{miningAlgorithm}}`.

Algunos mineros admiten una difficulty en la contraseña, como `d=0.01`. Déjala vacía salvo que el operador te haya pedido usar un valor específico. CC-MINE puede recordar una difficulty inicial adecuada para workers que regresan.

Un minero conectado puede necesitar algo de tiempo antes de que aparezca su primer submit. Recibir trabajo ya significa que el minero se ha unido al pool y puede empezar a buscar.

## [section_overall] Resumen general
Esta sección es el panel de control de CC-MINE. Combina la información más importante sobre el software en ejecución, la configuración del pool, el trabajo enviado, la actividad de la cola y las conexiones.

Un visitante puede usarlo para entender si el pool está vivo. Un operador puede usarlo para detectar comportamiento inusual antes de inspeccionar las secciones más detalladas de abajo.

## [overall_monitor] Monitor
El monitor es el front-end de CC-MINE. Es la página que estás viendo. Observa información de logs y de estado, pero no participa en la minería ni decide si un bloque es válido.

Esta línea muestra la versión del software monitor y su uptime. El uptime vuelve a empezar cuando el monitor se reinicia, por ejemplo después de mantenimiento o una actualización.

El código fuente debería estar disponible en la biblioteca de software de CommunityCoins:

`https://git.communitycoins.org/Communitycoins.Rooty/CC-MINE`

El open source permite a operadores, mineros y visitantes inspeccionar cómo llega el panel a sus conclusiones.

## [overall_cc_mine] CC-MINE
CC-MINE es el servidor Stratum entre los mineros y el nodo de criptomoneda. Da a los mineros el trabajo de bloque actual, recibe sus submits y reenvía candidatos de bloque útiles a Core.

Esta línea identifica la coin activa y la dirección Stratum pública:

`coin={{coin}} url=stratum+tcp://{{stratumHost}}:{{stratumPort}}`

Un minero se conecta a esta URL; los visitantes normales del sitio web no.

## [overall_config] Configuración
Esta línea muestra una pequeña selección de ajustes que determinan cómo se comporta el pool.

`poolTarget` es la share difficulty mínima que normalmente se asigna a los mineros. En `mode=auto`, CC-MINE la deriva de la network difficulty actual usando `autoFraction`. `targetBlockSeconds` es el intervalo de bloque previsto por el protocolo de la coin.

Un minero hashea repetidamente los datos actuales del bloque junto con un nonce cambiante. Cada resultado se compara con un target. Difficulty es una forma cómoda de expresar cuán raro debe ser un resultado suficientemente bueno: una difficulty más alta significa que se esperan más intentos antes de que uno tenga éxito.

La share difficulty controla con qué frecuencia un minero informa trabajo intermedio útil a CC-MINE. La network difficulty controla si un resultado es un bloque real de la blockchain. Cambiar la share difficulty no cambia la probabilidad subyacente del minero de encontrar un bloque.

## [overall_periodic] Periódico
CC-MINE envía periódicamente trabajo fresco desde su blocktemplate en caché. Esto actúa como un heartbeat y ayuda a los mineros a mantenerse sincronizados incluso cuando no ha aparecido un nuevo bloque durante algún tiempo.

El trabajo periódico no solicita por sí mismo un nuevo blocktemplate a Core y no implica que el trabajo válido anterior deba abandonarse.

## [overall_reconnect] Reconnect
Este mecanismo de seguridad opcional puede cerrar una conexión silenciosa después del timeout mostrado.

Está destinado solo a workers que antes enviaban submits regularmente y luego se detuvieron inesperadamente. Cerrar la conexión permite al minero establecer una sesión Stratum limpia. No es un castigo ni un worker ban.

Si la función está desactivada, CC-MINE simplemente mantiene la conexión abierta y continúa enviando trabajo periódico.

## [overall_core_throttle] Core throttle
Cada submit válido de un minero podría reconstruirse y enviarse al nodo de la blockchain. Sin embargo, un minero muy rápido puede producir muchos más candidatos de los que Core debería examinar inmediatamente.

Core throttle limita las llamadas directas a `submitblock`. El trabajo que llega demasiado pronto es aceptado por CC-MINE y colocado en la throttle queue en lugar de ser descartado.

`min` es el intervalo mínimo entre submits directos a Core. `acceptedCooldown` es el periodo de pacing después de que un worker ha encontrado un bloque aceptado. Ayuda al pool a respetar el ritmo de bloque previsto por la coin mientras conserva candidatos posteriores.

## [overall_achievements] Achievements
Los achievements son bloques de blockchain acreditados a workers vistos por esta instancia de CC-MINE.

Un bloque puede encontrarse mediante un submit directo a Core o recuperarse más tarde desde la throttle queue. Por tanto, los totales muestran resultados reales de minería exitosa, no shares ordinarias del pool.

Como la minería es probabilística, los achievements no llegan a intervalos perfectamente regulares. Un minero pequeño puede tener suerte ocasionalmente, mientras que un minero potente puede experimentar un largo vacío.

## [overall_submits] Submits
Un submit es el informe de un minero de que encontró trabajo que cumple la share difficulty asignada.

`submits=` es el total. `direct+` fue enviado directamente a Core. `throttled+` fue aceptado por CC-MINE pero diferido para proteger y pacer Core. `stale` ya estaba obsoleto y no podía contribuir a la punta actual de la blockchain.

Las tres primeras clasificaciones muestran cómo CC-MINE manejó inicialmente cada submit válido. El procesamiento posterior de la cola se muestra por separado bajo Flush y Throttle queue.

## [overall_flush] Flush
Flush muestra qué ocurrió cuando candidatos diferidos de la throttle queue fueron presentados más tarde a Core.

Un candidato flushed puede ser aceptado como bloque, rechazado porque su hash no es lo bastante fuerte para la network difficulty, o volverse stale porque otro bloque cambió primero la punta de la cadena.

Estos contadores describen una etapa de procesamiento posterior. No deben sumarse a las clasificaciones originales de submits, porque el mismo trabajo ya fue contado cuando entró en la cola.

## [overall_throttle_queue] Throttle queue
La throttle queue almacena temporalmente candidatos válidos que CC-MINE decidió deliberadamente no enviar inmediatamente a Core.

`added` cuenta entradas colocadas en la cola. `stalePurged` cuenta entradas eliminadas después de que un bloque externo o más nuevo hizo obsoleto su previous hash. `cleared` cuenta entradas eliminadas cuando el estado de la cola se reinicia deliberadamente, por ejemplo después de un bloque local aceptado.

Una cola grande puede ser normal cuando un minero muy potente se une a una red de baja difficulty. Una cola que sigue creciendo sin ser flushed o purged merece investigación.

La cola protege a Core sin tirar cada oportunidad diferida.

## [overall_connections] Conexiones
Esta línea resume la actividad de conexiones Stratum observada por el monitor.

`connected` es el número de conexiones consideradas actualmente activas. `disconnects` cuenta conexiones cerradas vistas desde que arrancó el monitor. `reconnects` cuenta resets deliberados de conexión submit-silence.

Los mineros pueden abrir más de una conexión TCP o reconectarse automáticamente. Por tanto, un disconnect no es automáticamente una falla, especialmente cuando el worker vuelve a aparecer activo poco después.

## [overall_last_summary] Último resumen
CC-MINE escribe periódicamente un resumen estadístico compacto. Esta línea muestra la hora del resumen más reciente junto con indicadores de actividad seleccionados, como el hashrate estimado y el mayor intervalo entre submits.

La marca de tiempo se convierte a la hora local del navegador. Un visitante en Canadá y un operador en Europa ven por tanto el mismo evento en su propia zona horaria.

Si esta línea deja de actualizarse mientras el resto del servidor debería estar activo, inspecciona los procesos monitor y CC-MINE.

## [section_round] Bloque actual / round
La minería ocurre en rounds. Un round comienza cuando CC-MINE recibe un blocktemplate con un previous-block hash concreto y termina cuando cambia la punta de la cadena.

Esta sección muestra el trabajo que los mineros están intentando actualmente, cuánto tiempo lleva el round y qué ha hecho CC-MINE con los submits durante ese round.

## [round_height] Height
Height es la posición del bloque que se está minando actualmente en la blockchain.

El bloque genesis está al principio; cada bloque aceptado aumenta la height en uno. Cuando este número cambia, los mineros deben trabajar en un nuevo blocktemplate.

## [round_job] Job
El job id es la referencia corta de CC-MINE para una pieza concreta de trabajo Stratum.

Vincula un submit de minero con la coinbase exacta, el previous hash, la block height y la difficulty que fueron emitidos. El job id también se incrusta en el texto coinbase de CC-MINE, lo que permite una comparación forense posterior con la blockchain.

Un job pertenece al worker y a la conexión para los que fue creado.

## [round_age] Age
Age muestra cuánto tiempo ha estado activo el blocktemplate actual.

Un round joven comenzó recientemente. Un round antiguo significa que ningún bloque competidor ha cambiado la punta de la cadena durante algún tiempo. La minería sigue siendo probabilística, por lo que un round puede ser mucho más corto o más largo que el target del protocolo sin que nada esté roto.

## [round_difficulty] Difficulty
Esta es la network o template difficulty reportada por Core para el bloque actual.

La network difficulty define la calidad que debe tener un hash para crear un bloque real de la blockchain. La ajusta el protocolo de la coin, no CC-MINE.

Un minero prueba diferentes nonces y produce hashes. La mayoría son fallos ordinarios. Un hash que cruza el network target puede convertirse en el siguiente bloque, siempre que esté basado en la punta actual de la cadena.

Difficulty no predice cuándo aparecerá el siguiente bloque; describe la probabilidad de éxito de cada intento de hash.

## [round_oeru_mode] OERU mode
Oerushield es un mecanismo de certificación opcional específico de eGulden. Esta fila solo se muestra cuando Oerushield está configurado para la coin activa.

`worker-direct` significa que la recompensa coinbase se asigna directamente a la dirección del worker. `certified-pool` significa que la dirección certificada del pool y las reglas de prueba OERU determinan la estructura coinbase de ese bloque.

Oerushield es específico de una coin y no forma parte de la minería Stratum ordinaria para otras CommunityCoins.

## [round_round_submits] Round submits
Estos contadores cubren solo los submits recibidos durante el round de bloque actual.

Ayudan a los operadores a distinguir los totales de largo plazo de lo que ocurre en el previous hash presente. Cuando empieza un nuevo bloque, los contadores del round comienzan de nuevo.

Un aumento repentino suele significar que se ha unido un minero potente o que la share difficulty asignada es baja para ese worker.

## [round_throttle_queue] Throttle queue
Este es el número de candidatos diferidos que actualmente esperan para el round activo.

Solo los candidatos basados en el previous hash actual pueden seguir siendo útiles. Cuando cambia la punta de la cadena, las entradas antiguas de la cola se vuelven stale y son purged.

El tamaño de la cola es por tanto estado operativo temporal, no un backlog que deba sobrevivir indefinidamente.

## [round_flush_status] Flush status
Flush status indica si CC-MINE está esperando, presentando activamente candidatos diferidos a Core, o no tiene trabajo útil de cola disponible.

El flushing normalmente comienza después del tiempo de pacing configurado. Esto evita que un worker de alto hashrate produzca bloques mucho más rápido que el intervalo objetivo previsto por la coin solo porque la network difficulty es temporalmente muy baja.

## [round_round_flush] Round flush
Estos contadores muestran el procesamiento de la throttle queue durante el round actual.

Separan los candidatos enviados a Core de las clasificaciones resultantes. Un flush submit es un intento; un flush aceptado es un bloque. En una red normalmente competitiva, la mayoría de los intentos no alcanzarán la network difficulty.

## [round_last_flush] Last flush
Esto registra la acción más reciente de la throttle queue para el round actual.

Ayuda a un operador a ver si el trabajo diferido realmente progresa. Se espera un valor reciente mientras una cola está activa; un valor antiguo con una cola creciente puede indicar que el flush timing o la comunicación con Core necesitan atención.

## [section_workers] Workers & achievements
Esta tabla muestra workers vistos hoy, incluidos mineros conectados que aún no han producido un submit.

Un worker normalmente se identifica por su dirección de pago. La tabla combina el estado actual de conexión, la difficulty asignada, las clasificaciones de submit y los bloques acreditados a esa dirección.

Es una vista operativa diaria, no un libro contable permanente.

## [workers_worker] worker
El worker es la identidad del minero presentada durante la autorización Stratum. En CC-MINE normalmente es una dirección de pago válida.

El panel acorta el valor visible para mantener la tabla legible, pero CC-MINE conserva la dirección completa para job ownership y construcción de coinbase.

## [workers_status] status
Status resume el estado de conexión observado más recientemente para el worker.

`connected` significa que CC-MINE ha suministrado trabajo en una sesión abierta. `active` generalmente significa que se observó actividad reciente de submit. Un worker puede estar conectado durante mucho tiempo antes de encontrar su primera share.

Como los mineros pueden reconectarse rápidamente, status es una observación y no un juicio permanente sobre el dispositivo.

## [workers_last_seen] last seen
Este es el tiempo desde que CC-MINE observó por última vez actividad relevante del worker, como autorización, entrega de trabajo o un submit.

Para un minero de bajo hashrate, un largo intervalo sin submits puede ser normal. El worker puede seguir minando trabajo válido incluso cuando ninguna share ha cruzado recientemente el target asignado.

## [workers_diff] diff
Esta es la share difficulty interna asignada al worker.

La share difficulty determina con qué frecuencia se espera que el minero informe trabajo calificante a CC-MINE. Está separada de la network difficulty y no cambia la probabilidad de que el minero encuentre un bloque real.

CC-MINE puede recordar una difficulty inicial segura y específica del worker a través de reconnects. Algunos firmware scrypt usan una wire scale diferente, mientras CC-MINE mantiene sus cálculos internos en una escala coherente.

## [workers_submits] submits=
Este es el número total de submits válidos observados para el worker hoy.

Equivale a las clasificaciones iniciales mostradas en `direct+`, `throttled+` y `stale`. La queue resolution ocurre más tarde y se muestra por separado bajo `flushed`.

Un recuento alto de submits no es lo mismo que un recuento alto de bloques. Las shares demuestran principalmente que el minero está trabajando y comunicándose.

## [workers_direct] direct+
Estos submits fueron reconstruidos y enviados directamente a Core.

Core decide entonces si el candidato es un bloque real, un resultado high-hash que no cumple la network difficulty, stale, duplicate o inválido de otra forma.

La submission directa está rate-limited para proteger el nodo y para pacer bloques aceptados después de que un worker acaba de encontrar uno.

## [workers_throttled] throttled+
Estos submits válidos fueron aceptados por CC-MINE pero no enviados inmediatamente a Core.

Se colocaron en la throttle queue porque otro submit directo fue demasiado reciente o porque el mismo worker aún estaba dentro de su periodo accepted-block cooldown.

Throttling no es un rechazo. Es manejo diferido diseñado para proteger a Core y preservar trabajo útil.

## [workers_stale] stale
Un submit stale se basa en trabajo que ya no está vigente.

Esto suele ocurrir porque otro bloque cambió la punta de la cadena antes de que llegara el resultado del minero. El submit pudo haber sido perfectamente válido para el round anterior, pero ya no puede extender la blockchain que Core considera actual.

El trabajo stale se descarta en lugar de ponerse en cola. Una pequeña cantidad es normal alrededor de transiciones de bloque; una tasa stale persistentemente alta puede indicar latencia, procesamiento de jobs antiguos o problemas de sincronización.

## [workers_flushed] flushed
Esto cuenta elementos de cola previamente throttled que más tarde salieron de la cola diferida.

Algunos fueron presentados a Core. Otros se volvieron obsoletos cuando un nuevo bloque cambió el previous hash o cuando la cola fue cleared después de un bloque aceptado.

Como estos elementos ya fueron contados bajo `throttled+`, `flushed` es una métrica de queue resolution y no se suma a `submits=`.

## [workers_blocks_found] blocks found
Estos son bloques de blockchain aceptados acreditados al worker.

El recuento combina descubrimientos directos y bloques recuperados mediante throttleFlush. La información de coinbase y job proporciona evidencia independiente de qué job del worker produjo el bloque.

La suerte en la minería varía. Los bloques encontrados deben evaluarse durante periodos largos, no como garantía basada en una muestra corta de hashrate.

## [workers_last] last classification
Esta es la clasificación operativa más reciente registrada para el worker.

Los valores típicos incluyen `direct`, `throttled`, `stale`, `flushed`, `work-sent` y `authorized`. Responde a la pregunta simple: ¿qué observó o hizo CC-MINE más recientemente para este worker?

## [section_summary] Resúmenes de 5 minutos
Estas filas condensan la actividad en intervalos regulares para que un operador pueda reconocer tendencias sin leer logs sin procesar.

Muestran hashrate estimado, clasificaciones de submits, bloques aceptados, actividad de cola e intervalos de tiempo. La tabla diaria se reinicia cuando el monitor archiva sus logs a medianoche.

Un resumen es una estimación operativa, no datos de consenso de la blockchain.

## [summary_time] time
La hora local del navegador en la que terminó el intervalo de resumen.

Los logs subyacentes también contienen un timestamp Unix absoluto, lo que permite mostrar correctamente el mismo evento en la zona horaria local de cualquier visitante.

## [summary_height] height
La template height activa en el momento del resumen.

Si se encontraron múltiples bloques durante el intervalo, este valor representa la height actual cuando se escribió el resumen, no necesariamente cada height cubierta por esa fila.

## [summary_mode] mode
Esto muestra el modo activo de pago o certificación en el momento del resumen.

Para coins ordinarias normalmente es `worker-direct`. En un pool eGulden con Oerushield habilitado puede cambiar a `certified-pool` según el estado de certificación del parent block.

## [summary_elapsed] elapsed
La duración real representada por la fila de resumen.

Normalmente está cerca de cinco minutos, pero el arranque del proceso, un reinicio o retrasos de scheduling pueden hacer que un intervalo sea más corto o más largo.

## [summary_mh_s] MH/s
Este es un hashrate nominal estimado, derivado de la share difficulty enviada durante el intervalo.

Es útil para ver tendencias, pero no es una medición directa del hardware. Intervalos cortos, suerte y cambios de share difficulty pueden hacer que difiera de la propia pantalla del minero.

El hashrate describe intentos por segundo, no bloques garantizados por segundo.

## [summary_submits] submits
El total de submits válidos recibidos durante el intervalo.

Debe corresponder a las clasificaciones iniciales direct, throttled y stale del intervalo. Está separado de los resultados posteriores de queue flush.

## [summary_direct] direct
El número de submits enviados directamente a Core durante el intervalo.

Un submit directo es un intento de que Core evalúe un candidato de bloque reconstruido. La mayoría de los submits directos no se convertirán en bloques, salvo que la share difficulty del worker esté en o por encima de la network difficulty.

## [summary_throttled] throttled
El número de submits válidos diferidos a la throttle queue durante el intervalo.

Un número alto puede ser totalmente normal cuando un rig potente mina una coin de baja difficulty. La cola existe para que estos submits no inunden Core.

## [summary_stale] stale
El número de submits identificados como obsoletos durante el intervalo.

El trabajo stale no se envía a Core y no se guarda para uso posterior. Registra la carrera inevitable entre mineros, redes y nuevos blocktemplates.

## [summary_acccd] accCD
Accepted-block cooldown cuenta submits throttled porque el mismo worker encontró recientemente un bloque aceptado.

Este es el mecanismo de block-pacing del pool. Permite que la blockchain siga su intervalo objetivo previsto incluso cuando un minero es mucho más potente de lo que requiere la network difficulty actual.

El nuevo trabajo sobre el previous hash actual se pone en cola durante el cooldown; el trabajo antiguo sobre el previous hash ya aceptado es stale y se descarta.

## [summary_corecd] coreCD
Core-submit cooldown cuenta submits throttled porque otro candidato fue enviado a Core demasiado recientemente.

Esta es protección a corto plazo del nodo. Evita ráfagas de llamadas repetidas a `submitblock` mientras permite que candidatos diferidos sigan disponibles en la throttle queue.

## [summary_accepted] accepted
El número de bloques aceptados por Core durante el intervalo.

Aceptación significa que el nodo consideró el bloque reconstruido válido para su punta de cadena actual. El bloque puede necesitar confirmaciones adicionales antes de considerarse profundamente asentado.

## [summary_flushblocks] flushBlocks
El número de bloques aceptados recuperados desde throttleFlush durante el intervalo.

Estos bloques demuestran por qué se conserva el trabajo diferido: un candidato retenido intencionalmente aún puede convertirse en el bloque ganador cuando llega su tiempo de pacing.

## [summary_queue] queue
Esto resume el tamaño o la actividad de la throttle queue al final del intervalo.

Compáralo con submits throttled, actividad de flush y stale purges para entender si la cola está creciendo, siendo procesada o invalidada por bloques externos.

## [summary_maxgap] maxGap
Este es el mayor intervalo observado entre submits durante el periodo.

Para un worker rápido, un intervalo inesperadamente grande puede indicar un minero o conexión atascados. Para un worker pequeño, intervalos largos pueden ser estadísticamente normales porque encontrar una share es probabilístico.

## [summary_lastage] lastAge
Esto registra qué tan viejo era el submit más reciente cuando se escribió el resumen.

Es principalmente un valor diagnóstico. No debe interpretarse como prueba de que un minero está desconectado, porque un minero de bajo hashrate puede seguir trabajando mucho tiempo sin encontrar una share calificante.

## [section_explorer] Compact explorer
El compact explorer lista bloques observados recientemente y acreditados por CC-MINE.

No reemplaza a un explorador completo de blockchain. Su propósito es conectar eventos del pool con block height, difficulty y el worker que extrajo el bloque.

## [explorer_block_height] Block Height
La blockchain height del bloque aceptado.

Height proporciona una posición estable en la historia de la cadena y permite a un operador comparar la entrada del panel con Core o con un explorador externo.

## [explorer_age] Age
Cuánto tiempo ha pasado desde que se observó el bloque.

El valor se calcula en el navegador del visitante, por lo que visitantes en diferentes zonas horarias pueden interpretar el evento de forma coherente.

## [explorer_difficulty] Difficulty
La network difficulty asociada con el bloque observado.

La difficulty puede permanecer sin cambios durante varios bloques. El panel repite o arrastra el valor para que cada fila siga siendo comprensible por sí sola.

## [explorer_extracted_by] Extracted By
El worker o dirección acreditado por extraer el bloque.

Para worker-direct mining, esto normalmente coincide con el destino de recompensa codificado en la transacción coinbase. Certified-pool mode puede usar intencionalmente la dirección certificada del pool.

## [section_events] Live events
Live events muestra cambios operativos recientes a medida que ocurren.

Los ejemplos incluyen nuevos templates, trabajo enviado, submits directos, throttling, trabajo stale, bloques aceptados, actividad de cola y disconnects significativos. La lista está diseñada para observación, no como un audit log completo.

## [events_time] time
La hora local del navegador en la que ocurrió el evento.

Los logs de CC-MINE conservan un timestamp de servidor legible junto con Unix time. Esto mantiene archivos legibles para humanos mientras permite una visualización universal en hora local.

## [events_type] type
La categoría del evento agrupa actividad similar.

Los tipos típicos incluyen `work-sent`, `direct`, `throttled`, `stale`, `achievement`, `new template` y `disconnect`. La categoría facilita escanear un flujo de eventos ocupado.

## [events_event] event
Una breve descripción de lo que ocurrió.

Este campo puede incluir una block height, queue reason, worker, timeout o clasificación. Para un análisis forense detallado, usa los logs estructurados y el job id incrustado en el texto coinbase de CC-MINE.

---

Entender cómo funciona un sistema es más importante que poseer un token que lo usa.

Proof of Work hace que el esfuerzo computacional sea verificable de forma independiente. Open source hace que las reglas sean inspeccionables. La operación comunitaria hace visible la responsabilidad.

El conocimiento es la primera inversión.
