# W2W (Word to Word) · pendientes y estado

> Memoria del proyecto entre chats. **Léelo antes de empezar** y actualízalo al terminar.
> Lo mantiene al día la bitácora nocturna y el cierre de cada sesión.

_Última actualización: 2026-12-16 (servidor de F3–F7 publicado; interruptor apagado; falta F2 en el iMac)_


- 16-dic: librerías al día (`composer audit` 49 → 0, commit fccddbb; 474 tests ✓). Web Push (minishlink 11.0.1) sin test propio: revisar que lleguen los avisos.
## El camino de 0 a 100 · servidor (23-dic) — PUBLICADO el 25-dic con su OK
- **25-dic**: copia `~/Backups/w2w/database-20261225-0958-before-journey.sqlite`, main en 07aad15, 5 tablas creadas. Interruptor en «testers»:
  1 cuenta de 14 lo ve; las demás reciben 404. App: **parche 5 de Shorebird (ios 1.0.17+19)**, solo Dart. Shorebird avisó de que solo
  comparte el 82,9 % del código con la versión instalada: mirar si la app va más lenta. **Falta que lo pruebe en su iPhone**; Android sin compilar.
Contrato: `docs/contrato-camino.md`. Números en `config/journey.php`. Detrás de `W2W_MODULES`, como «Mira y dilo».
- **Rutas**: `GET /api/journey`, `POST /api/journey/test`, `…/test/{id}/finish`, `POST /api/journey/suggestion`; `test=<id>` y `mistakes=1` en
  `/api/look` y `/api/sentences`. 5 tablas nuevas (`2026_12_23_000003`), nada se cambia en las que hay: al publicar hace falta migrar, con copia antes.
- **Porcentaje**: palabras o frases distintas dichas bien alguna vez (40 palabras, o el 80 % de las frases de la etapa). Nunca baja. Al llegar se abre la prueba.
- **Prueba**: 10, solo la primera respuesta, 60 min; ≥ 8 bien, media < 2 s y 4 turnos con Brainy durante la etapa.
- **Contenido**: etapas 2 y 4, 20 frases cada una (`database/data/journey_sentences.php`), con emoji o foto y pista en español. Etapas 5–10: «Próximamente».
  Cada frase dice qué no puede faltar (`SentenceParts`): am/is/are, a/an/the, -s, don't/doesn't, in/at/to/on.
- **Hoy**: 4 pasos sacados de lo practicado. Brainy cansado o sin IA no bloquea el día, pero la prueba sigue pidiendo la charla. Solo se guarda cuántos turnos.
- **Sugerencias**: reglas, sin IA; rechazada = 7 días sin ella. «Reiniciar» también borra el camino. Tope diario nuevo para las respuestas con voz (400 por alumno).
- **Frases revisadas por Reynaldo (25-dic)**: «carro» en vez de «coche» (también en «El carro está parando», etapa 3) y «She reads every night» en vez de «She reads a book» (publicado el 25-dic).
- **Falta**: medir con voces la «-s» final y «I'm» (los umbrales son los de «the dog's»); probarlo con la app y en un teléfono.
## Un solo botón y 3 pestañas · la app (23-dic) — PUBLICADA en iPhone el 25-dic (parche 5)
- **Qué es**: Hoy (un botón «Empezar», 4 pasos y como mucho una sugerencia) · Practicar (Hablar, Palabras, Oído) · Yo (las 10 etapas, la prueba,
  progreso, unidades, Brainy y ajustes). Código en `mobile/lib/features/journey/` (tres capas). Contrato: `docs/contrato-camino.md`.
- **Interruptor**: lo decide el servidor (`GET /api/journey`). 404 = las 5 pestañas de siempre. Se recuerda en el teléfono por cuenta; un fallo de red
  nunca lo cambia.
- **Arreglo que nota todo el mundo**: abrir la app sin internet ya no cierra la sesión (antes borraba el token); solo un 401 lo hace.
- **También**: al salir de la charla con Brainy o de un error mientras graba, el micro se cierra.
- **Falta**: probarlo en un iPhone de verdad; Android sin compilar.
- «Tus errores» de las charlas ya no salen en el paso «Lo que fallaste» (el servidor cuenta imágenes y frases): siguen en Practicar.

## «Mira y dilo» · pantalla y tiempos (23-dic) — servidor PUBLICADO; app 1.0.17+19 COMPILADA, sin instalar (rama `look-and-say`, incluye F2)
Pedido de Reynaldo: «que mida el tiempo en reaccionar y pronunciar además de evaluar».
- **App** (`mobile/lib/features/look/`, tres capas; Practicar → «Mira y dilo», solo si el servidor lo ofrece): 10 dibujos; abre el
  micro, 0,5 s después sale el dibujo, y del propio WAV se saca reacción (dibujo → voz) y duración (`findSpeech`, pasos de 10 ms).
  Acierto = pasa solo; fallo = espera. «No la sé». Final: aciertos, reacción media frente a la de antes y las que volverán.
- **Servidor**: `GET /api/look`, `POST /api/look/{word}` (audio + `reaction_ms` + `speak_ms`, o `skipped`). Primero la nota de
  pronunciación contra la palabra esperada (≥ 60 = la dijo; Azure, 0,5 s); si duda, Whisper local (sinónimos). Medido con voces
  sintéticas: Whisper solo entendía el 73 % de las palabras sueltas; con la nota, 25 de 27 (las que riman, door/store, cuelan). Detrás de `W2W_MODULES`. Tabla nueva `look_attempts` (creada). No toca FSRS: usa las 253 palabras, no solo las estudiadas (él solo tenía 7 con dibujo).
  Vuelven antes las falladas y las que tardan > 3 s (`modules.look.slow_ms`). Homófonos y cifras («2», «son») cuentan.
- **23-dic, con su OK**: copia `~/Backups/w2w/database-20261223-1231-before-look.sqlite`, servidor en main (0a4138d), tabla creada.
  Release de Shorebird **ios 1.0.17+19** (development) y `W2W-1.0.17-iPhone.zip` en iCloud. Su iPhone tenía la 1.0.15 (17): esta
  trae también la F2, así que hay que probar lo de la F2 (grabar, recordatorios, modo avión). Android 1.0.17: sin compilar.
- **1.ª prueba en su iPhone (23-dic, 1.0.17 instalada por el iMac)**: 2 bien, 2 saltadas, 6 mal; 4 de las 6 eran un fallo de la app: un
  ruido de la sala contaba como voz y el micro se cerraba antes de que hablara. Arreglado en la rama (`QuietStart`: mide el ruido
  antes del dibujo y pide 2 lecturas seguidas; sin voz tras el dibujo no se envía nada; se manda solo el trozo de la palabra).
  **Parche 1 de Shorebird (ios 1.0.17+19) publicado el 23-dic con su OK**; falta que lo pruebe. El servidor apunta en el log por qué rechaza cada una.
- **3.ª ronda, ya con el parche: 8/10, reacción 1,4 s.** Parche 2: loader de W2W.
- **Fotos reales (23-dic, pedido suyo: «cambiar a fotos»)**: prueba con 20 (`public/look/<palabra>.jpg`, 720 px, CC0 / dominio público,
  créditos en `credits.json`). El servidor manda `photo` y pone primero las palabras nuevas con foto; sin foto, el emoji. La app
  carga la foto ANTES de abrir el micro. Para añadir más: dejar el JPG (< 150 KB) y su crédito; no hace falta tocar la app.
- **Rondas 4 y 5, con fotos (parche 3): 8/10 y 10/10**, reacción 1,3–1,4 s. Tocaba «No la sé» por error (salía donde estaba
  «Siguiente»): ahora aparece a los 2,5 s y, si ya había dicho algo, cuenta lo dicho. **Publicado en el parche 4 (23-dic)**.
- **Siguiente (23-dic, decidido por él): frases con foto** («I need a coffee»). Enseñarle el diseño antes de programar.
- **Etapa 3 del camino, frases con dibujos (23-dic, con su OK al diseño)**: plan en `docs/plan-camino.md`. `GET /api/sentences` y
  `POST /api/sentences/{key}` (tabla nueva `sentence_attempts`), `SentencePractice` (reglas, sin IA: quién + is + -ing; dice qué falta) y
  pantalla «¿Qué está pasando?» en Practicar (misma pantalla que «Mira y dilo», `LookKind.sentences`; si es «casi», se repite completa).
  Decide Azure comparando con la frase esperada, porque Whisper «arregla» los errores. Medido con voces sintéticas: 20 de 22 (cuelan
  «She opening the door» y «The car stopping», donde la s se funde). **PUBLICADO el 23-dic con su OK**: copia `~/Backups/w2w/database-20261223-1810-before-sentences.sqlite`, servidor en main (bf1c885), tabla creada, parche 4 (ios 1.0.17+19). Falta que lo pruebe en su iPhone.
- **Dibujos animados para las frases (23-dic, hechos con código, gratis)**: `tools/look-clips/` (`scenes.js` + `render.py` → WebP animado,
  480 px, 24 fps, 3 s, 350–560 KB). 10 escenas «be + -ing». En `public/look/clips/`.
- **Rumbo (23-dic, decidido por él)**: «hay mucha información regada» → sintetizar la app; y un camino lógico y educativo de 0 a 100, donde la
  IA sugiere cambios según cada alumno. Propuesta: 3 pestañas (Hoy con un botón · Practicar · Yo). Falta su OK al diseño.
- **Idea (23-dic, suya)**: cámara frontal para la pronunciación → «modo espejo» (labios y mandíbula, vídeo solo en el teléfono); necesita
  versión nueva con permiso de cámara. Después de que «Mira y dilo» vaya bien.
- **Falta**: probarla; si va bien, fusionar `look-and-say` en main (lleva `f2-riverpod3` dentro).
  **Sin probar en un teléfono**: el retraso real del micro del iPhone (con AirPods el tiempo saldrá algo más alto).
## Registro de seguridad (23-dic-2026) — PUBLICADO el 23-dic
- `LogSecurityEvents` anota en `storage/logs/security.jsonl` entradas buenas y fallidas (API, registro y contraseña nueva), 429, 403, escáneres y
  errores 5xx, para la pantalla «Seguridad» del panel. Nunca contraseñas, códigos ni correos completos.
- Falta: OK de Reynaldo para fusionar a main. El mismo código va en las 8 apps: un arreglo aquí se copia a las demás.

## F2 · versión 1.0.16 (+18) COMPILADA (16-dic) — rama `f2-riverpod3` (063880b), aún NO en main
- Flutter 3.50.3 + Riverpod 3.5 + go_router 18, notificaciones 23, record 7, secure_storage 11… Hecha en la PC (Flutter en ~/development/flutter); iMac solo compila.
- Shorebird: **release android 1.0.16+18** (AAB en iCloud `W2W-1.0.16-18.aab`) y **release ios 1.0.16+18** (`W2W-iPhone.zip` en iCloud, development).
- Falta (Reynaldo): subir el AAB a Play (prueba interna), instalar en el iPhone, probar recordatorios/alertas de Brainy, grabar voz, modo avión, Verbos. Si va bien → merge de `f2-riverpod3` a main.
- Parches desde ahora: `shorebird patch --platforms=android|ios --release-version=1.0.16+18`. El Flutter global del iMac quedó en 3.50.3.

## Módulos · servidor de F3–F7 PUBLICADO (16-dic-2026) — interruptor APAGADO
Todo detrás de `W2W_MODULES` (off). 547 tests ✓. Falta la parte de la app (Flutter, tras la F2 en el iMac) y la F8 (limpieza).
- **F5** (54ab514) prueba del módulo: `POST /api/modules/{n}/test` (30 palabras, falladas primero, solo el español) y `/test/answer` (como «dila en inglés»; sin IA, sin tocar FSRS ni XP). ≥80 % → aprobado y se abre el siguiente; si no, lista de falladas y puede repetir ya. Estado en caché 24 h; resultado en `module_progress`.
- **F3** (bacf8ac) `GET /api/modules/{n}/pack`: palabras del módulo + `version`. Solo actual, siguiente al 80 %, pasados/saltados. Sin audios: la app los pide a `/api/tts`.
- **F4** (7eac32d) `POST /api/words/{word}/speak-review` (`mode` say|explain, `heard` o `audio`, `word_score` opcional).
  say: sin IA; español = mal. explain: IA con tope 40/alumno y 800/app al día (`config/modules.php` → `speak_review`); español al inicio = bien.
  Pendiente decidir: formas irregulares (went, gave); la nota de pronunciación la manda la app (no gasta Azure de más).
- **F6** (6b98b99) ritmo: `pace:weekly` lunes 05:00; ±5 (≥90 % y ≥5 días sube; <70 % o >50 atrasados baja); 5–40. `GET /api/pace`; `PUT /api/settings` acepta `daily_new_auto` con módulos encendidos. Umbrales en `config/pace.php`.
- **F7** (e0f397e) entrenador: `coach:weekly` domingo 18:00 (Nueva York); fallos, pronunciación floja, 5 ejercicios; consejo con IA (1/alumno, 100/app al día, solo con correo verificado) o plantilla. `GET /api/coach` (204 si no hay).
  Preguntas abiertas: ¿informe aunque no estudie?, ¿mejor lunes temprano?, idioma del consejo en el curso de español.
- **Web** (1041c75, decisión 9): tarjeta del módulo en Hoy (módulo, nivel, barra, dominadas, «ya puedes hacer la prueba en la app», siguiente bloqueado). 404 = no se ve nada. **No vista en un navegador.**
- **Arreglo** (21910e4): si el nivel está por encima de todos los módulos (C1), el último pasa a ser el actual.
- **Vista previa en producción (16-dic, sin guardar)**: cuenta 1 → módulo 1, 20/día fijo; cuenta 115 (B1) → 11 aprobados, actual 12; 3 cuentas C1 → actual 29 tras el arreglo; nadie ha empezado (module_progress vacío).
- **ENCENDIDO solo para Reynaldo (16-dic, con su OK)**: `W2W_MODULES=testers` y `MODULE_TESTERS=1` en el `.env` de producción. Apagar: borrar esas dos líneas.
- Idea pendiente para el panel: tabla por alumno (id, palabras, nivel, módulo, último día), sin nombres.
- **«Mira y dilo»** (428375c, idea 11): `mode=look` en speak-review; ves el emoji y dices la palabra. 253 palabras elegidas a mano con sinónimos (`database/data/look_words.php`); el pack trae `picture`. Sin IA. Reynaldo confirmó (16-dic) que las palabras con el mismo dibujo se acepten entre sí (house/home, film/movie, sea/ocean).

## Módulos · F1 hecha y PUBLICADA (16-dic-2026, 3fee4c8; migraciones corridas tras copia en ~/Backups/w2w) — interruptor APAGADO
Plan: `docs/plan-modulos.md`. Solo servidor; los alumnos no notan nada (`W2W_MODULES=off` por defecto).
- **7 migraciones aditivas** (`2026_12_16_000001`…`07`): `words.module` (rellena 100 por módulo, por curso, solo palabras
  generales), `module_progress`, `review_logs`, `users.daily_new_auto` + `grading_mode`, `pace_changes`, `coach_reports`,
  `daily_counters`. Se corren solas al hacer push → **copia de la base antes y OK de Reynaldo**.
- `config/modules.php`: `W2W_MODULES=off|testers|on`, `MODULE_TESTERS=1,2`. `GET /api/modules` (404 si está apagado para ti).
- `ModuleService::ensureStarted`: el paso de los alumnos que ya hay (la primera vez que abren Módulos), y `daily_new` 10 → 20 automático.
- **Ver cómo quedaría cada alumno, sin guardar nada**: `php artisan modules:carry-over` (por defecto NO guarda; `--apply` guarda).
- Historial de repasos: cada repaso FSRS deja una fila en `review_logs` (botones = `tap`, manos libres web = `voice`,
  «Enséñale una palabra» = `spoken`). La app Flutter aún no manda `method` (sale como `tap`) hasta la F3/F4.
- Tests: 474 ✓ (+21). Falta: mirar la salida de `modules:carry-over` en producción antes de encender, y F2 (iMac).
- **16-dic: Reynaldo aceptó las 10 decisiones del plan** (todas mis recomendaciones; ver `docs/plan-modulos.md`):
  Riverpod 3 como versión en tiendas antes de lo nuevo (F2 tras Amazon), Camino → «Situaciones», prueba de 30 palabras,
  Freelance/Familia/personales fuera de módulos, `session/` no se migra ahora, español cuenta como «bien» al inicio,
  repaso alterna «dila» / «explícala», `daily_new` 10 → 20 automático, la web solo la tarjeta, encender primero solo para él.

## Versión de mantenimiento (anotado 16-dic, NO empezada) — después de la de Recado
- Flutter 3.47.9 (iMac) → 3.50.x (Dart 3.14). Riverpod 2.6.1 → 3.5 (2 `StateProvider` → Notifier, 11 `AutoDispose…`; `dart fix`).
- go_router 16 → 18, flutter_local_notifications 19 → 23, google_fonts 7 → 9, in_app_update 4 → 5, record 6 → 7,
  flutter_secure_storage 10 → 11, timezone 0.10 → 0.11.
- Cada función que se toque pasa a tres capas (hoy ninguna de las 14 tiene `domain/`).
- Decidido 16-dic: hacerla DESPUÉS de la herramienta de Amazon (una app a la vez), con versión nueva en tiendas y prueba en los dos teléfonos. Reglas nuevas de Flutter en ~/.claude/CLAUDE.md (Riverpod 3, tres capas, dio, go_router).

## Estado actual
- **Servidor** Laravel en esta carpeta, publicado en `w2w.huergalabs.dev` por el túnel de Cloudflare (procesos en el panel).
- **App Android** (`mobile/`, Flutter): **1.0.15 (17)** compilada con Shorebird el 03/12 (falta subirla a Play); **1.0.14 (16)** en Play (prueba interna) con Shorebird; parches 1–3, **4** (15/11: protector de racha, informe semanal, recordatorio automático) **5** (loader al pensar), **6** («I heard» y consejos en Oído), **7** (nota por voz más tolerante) **8** (avisa «repeat/slower» para la escalera) **9** (registro con código de invitación) **10** (loader «Evaluando…» en errores para repasar) **11** (errores: «Dilo así:» con la frase correcta desde el principio) **12** (errores: tocar el micro para terminar, espera de silencio 1,1 s) **13** (mini-taller de la palabra que fallas) y **14** (manos libres: tocar la barra para terminar, consejos en paralelo), todos del 15/11; **15** (16/11: loaders de Taller/Sonido y Oído) **16** (16/11: shadowing de la unidad en la app) **17** (17/11: prueba de la unidad —conversación con nota— en la app) **18** (18/11: Brainy, la mascota) y **19** (18/11: cuidados de Brainy y Modo Brainy).
- Tests: servidor 280 ✓ (19/11), app 189 ✓ (+2 saltados), `flutter analyze` limpio (19/11). Último parche de Shorebird: **26** (19/11).
- Repasos con **FSRS** desde el 15/11 (`VOCAB_SRS=classic` en .env vuelve al sistema de saltos fijos).
- iPhone: web en pantalla de inicio y, desde el 15/11, **app nativa instalada con Xcode** en el iPhone Air (R3Y), firma del equipo PTJG6N43MX válida hasta 15/11/2027. Reinstalar: `flutter build ios --release` y `xcrun devicectl device install app --device <id> build/ios/iphoneos/Runner.app`. Sin notificaciones push de Apple (los avisos son locales). Se instala por wifi (el iPhone está emparejado en red local); no caduca a los 7 días: firma de pago hasta 15/11/2027.
- Voz (03/12, noche): **Azure otra vez primero** (recurso `w2w-speech` en el plan **F0 gratis**, suscripción Pay-As-You-Go, alerta de gasto de **$1**). Orden de voces: audio ya guardado (de cualquier voz) → Azure → Brainy (`en_male`, local) → Kokoro (si hay `KOKORO_URL`) → voz del teléfono. Oír: Azure (frases cortas) → Whisper local. Nota de pronunciación: solo Azure.
- **Publicación automática**: cambios en `main` de GitHub → tests → migrar (panel → «Publicación»). La app Android va por parche aparte.

- **Publicación 6-dic noche:** servidor `c9ae62c` (migración `add_brainy_talk_to_pets` corrida por la publicación automática),
  Shorebird **parche 1 sobre 1.0.15+17**. Ojo: la 1.0.14 de Play NO recibe este parche (la 1.0.15 tiene cambios nativos):
  **falta subir la 1.0.15 (17) a Play**. Agente `w2w` del panel = **claude-haiku-5-5, modo claude** (cuesta por frase; topes
  20/alumno y 600/día). Sin probar con la IA real ni en teléfono.
- **iPhone con Shorebird desde el 6-dic:** `shorebird release ios --flutter-version=3.47.9 --export-method development`
  (release **1.0.15+17 iOS**, publicada). Instalar el .app del archivo (`build/ios/archive/Runner.xcarchive/Products/Applications/Runner.app`,
  zip en iCloud W2W-iPhone.zip). Desde ahora, cambios solo Dart → `shorebird patch --platforms=ios --release-version=1.0.15+17`.

## 6b · «Enséñale una palabra» (10-dic-2026) — **APAGADO el 16-dic** (`W2W_TEACH_ENABLED=false` por defecto)
Estaba ya en `main` y en producción (web) aunque aquí ponía «sin fusionar». Decisión 16-dic: no se usa con Brainy; su
corrector se reutiliza para el **repaso hablado normal** (ver `docs/plan-modulos.md`, fases F0–F8). El código se borra en la F8.
Aprobado por Reynaldo. Brainy pregunta por una palabra que toca repasar («What does "borrow" mean?»), lo dice en voz alta y
escucha solo (manos libres; tocar el micro termina). Lo que explicas **cuenta como el repaso FSRS** de esa palabra.
- **Servidor**: `GET /api/pet/teach` (siguiente palabra vencida; las ya contestadas hoy van al final), `POST /api/pet/teach`
  {word_id, audio | text}, `DELETE /api/pet/memory` («Olvidar todo»). Solo palabras propias y **vencidas hoy** (una segunda
  respuesta da 422: no se puede farmear). Silencio = no cuenta. `GET /pet` trae `teach {due, available}` y `memory {facts, taught}`.
- **Audio**: solo el **Whisper local** (`PronunciationService::whisper`); nunca Azure ni el navegador. Whisper caído → 503
  «Brainy no puede oírte ahora».
- **Nota**: la IA por la pasarela del panel (`ClaudeService::gradeDefinition`, agente `w2w` = Haiku 5.5 según las notas):
  RIGHT → `good`, PARTLY → `hard`, WRONG → `again` (+ XP `review`/`review_again`, que ya da merienda a Brainy). Topes:
  `W2W_TEACH_DAILY_AI` (30/alumno/día) y `W2W_TEACH_GLOBAL_DAILY_AI` (600/día). **Coste**: ~350 tokens de entrada + 1-2 de
  salida ≈ **$0,00004 por respuesta** (más las instrucciones fijas del agente en el panel); como mucho ~$0,001/alumno/día y
  ~$0,03/día para toda la app. Pasado el tope o si la IA falla → **comprobación gratis por palabras clave** (palabras en común
  con `definition`, `definition_easy` y `gloss`; decir la traducción en español = «partly»).
- **Mal** → Brainy «no lo entendió» y enseña la definición fácil (`definition_easy`) y la traducción. **Bien** → Brainy prueba la
  palabra con la frase de ejemplo, y la palabra entra en `pets.taught` (últimas 5): la usa en su saludo («You taught me the
  word "borrow"…») y en la charla (va primera en las palabras del día y el prompt de `brainyTalk` la menciona).
- **Solo curso en-es** (inglés). En es-en no sale el botón y la API da 404 (las preguntas y la nota están en inglés).
- **Migración nueva (aditiva)**: `2026_12_10_000001_add_teach_to_pets` (`taught` TEXT null, `teach_day` DATE null, `teach_ai`).
  Se corre sola al publicar → **hace falta el OK de Reynaldo**.
- **App (solo Dart, sin iconos ni imágenes nuevas)**: en **Modo Brainy** (`PetHome`) un botón «Enséñale una palabra (N)» solo si
  hay palabras vencidas; abre `BrainyTeachPage` (`features/pet/presentation/brainy_teach.dart`). Con el Modo Brainy apagado no
  cambia nada. Ajustes → Brainy: tarjeta «Lo que Brainy recuerda de ti» + «Olvidar todo» (solo sale si recuerda algo).
- **Web**: lo mismo en `pet.js` (v4, caché `wtw-shell-v57`): botón en Modo Brainy, solo graba WAV (no usa el reconocimiento del
  navegador), y «Olvidar todo» en Ajustes.
- Tests: servidor **452 ✓** (+16 `BrainyTeachTest`, +1 `WebAppParityTest`); app **247 ✓** (+10 `brainy_teach_test.dart`, +2
  saltados), `flutter analyze` limpio (en el iMac, copia temporal).
- **Falta**: OK de Reynaldo → merge a main (publica y migra solo); parche de Shorebird
  (`shorebird patch android --release-version=1.0.15+17` y `--platforms=ios`, con `--dry-run` antes); reinstalar en el iPhone.
  **No probado**: con la IA de verdad ni con el Whisper de verdad (solo respuestas falsas), en teléfono, ni en el navegador real.

## Códigos de invitación con curso (9-dic-2026) — **YA en main y en producción** (commit 0e50fae; comprobado 16-dic)
Problema: un compañero de trabajo (habla inglés) se registró con el código «Trabajo» y cayó en el curso 1 (inglés para
hispanohablantes), porque el código no traía curso y el curso 2 «Spanish for English speakers» (es-en) está apagado.
- **Migración nueva (aditiva)**: `2026_12_09_000001_add_course_to_invitation_codes` (`invitation_codes.course_id` null, FK a
  `courses`, se pone en null si se borra el curso). Los códigos viejos quedan en null = como antes. Se corre sola al publicar
  → hace falta el OK de Reynaldo.
- **Registro**: si el código trae curso, el alumno entra en ese curso **aunque esté apagado** (el código es el permiso) y gana
  al curso elegido en el formulario. Sin curso en el código, todo igual (el formulario solo acepta cursos abiertos).
- **Idioma de la pantalla**: no hizo falta tocar nada: `profile.spanish.ui` ya sigue el `from` del curso (es-en → inglés).
- **«Qué aprendes»** (`CourseController::available`): además de los abiertos, el alumno ve el curso que estudia ahora y el de
  su código, aunque estén apagados (puede ir al inglés y volver). Los demás alumnos siguen sin verlo.
- **Comando**: `php artisan invites create --uses=3 --note="Trabajo" --course=es-en`; `invites list` devuelve también
  `courses` y cada código su `course`. Curso que no existe → «Ese curso no existe.».
- **Panel** (rama `invite-course` en huergalabs-admin): Invitaciones → «Nuevo código» → select **Curso** (Ninguno por defecto;
  los apagados salen con «(aún cerrado)») y columna «Curso» en la tabla. Con una W2W vieja (sin `courses`) el select no sale.
- **App**: sin cambios (solo servidor): ni parche de Shorebird ni versión nueva.
- Tests: servidor **431 ✓** (+6, `InviteCourseTest`); panel 700 ✓ (+4 en `AppInvitesTest`).
- **Falta**: OK para fusionar y publicar (W2W primero, luego el panel); crear el código es-en y mandárselo; el compañero que ya
  se registró sigue en en-es: moverlo (como a Jeremy) o que se cambie él si se le añade a `COURSE_TESTERS`.
  No probado en el navegador ni en el teléfono.

## La etapa de Brainy nunca baja (10-dic-2026, rama `pet-never-down`, **sin publicar**)
Decidido por Reynaldo (10-dic): la etapa del cerebro **nunca baja**, aunque bajen los puntos. Nombres y dibujo igual.
- Ya existía desde el 18/11 (`pets.stage_max`, migración `2026_11_18_000001_create_pets`, ya en producción): `GET /api/pet` da
  `stage` = la mayor entre la de los puntos y la guardada; en una etapa conservada la barra (`stage.progress`) queda en 0.
- **Arreglo nuevo**: dos peticiones a la vez podían escribir una etapa vieja (más baja) o perder una línea de la historia.
  Ahora `PetCare::grow` guarda con «comparar y escribir» sobre el `stage_max` leído (reintenta si cambió) y la forma adulta
  solo se fija si estaba vacía. **Sin migraciones**, mismas claves en la respuesta.
- App (Flutter) y web: **sin cambios** (ya ponen la barra entre 0 y 1 y «Faltan N puntos» nunca es negativo). Sin parche.
- Tests: `PetNeverDownTest` (4). Servidor **429 ✓** (con un APP_KEY de prueba: las carpetas de desarrollo no tienen .env).
- **Falta**: OK de Reynaldo → merge a main (se publica solo). No probado en teléfono ni navegador real.

## Hablar con Brainy (6-dic-2026, **PUBLICADO 6-dic 11:16 pm** con OK de Reynaldo, junto con los verbos)
Pedido de un usuario (3-dic): hablar con Brainy. Commits `29110e2` (+ arreglo y estas notas). **Falta el OK de Reynaldo para publicar.**
- **Servidor**: `POST /api/pet/talk` (`BrainyTalk`, `PetTalkController`, `throttle:12,1`). Brainy habla en su papel (aprendiz curioso y
  amable, pregunta por tu día, usa las palabras de hoy, nivel CEFR, corrige suave con FEEDBACK/FIX/USED; respuesta cortada a 3 frases/320
  letras). La IA solo se llama en un turno del alumno; la frase de apertura es texto fijo por ánimo y nombre (`GET /pet` → `talk`
  {opener, left, limit}). Sesión de habla `scenario=brainy` (Whisper, cuenta minutos hablados). `POST /pet/{feed|play|clean|medicine}` sigue
  igual para apps viejas.
- **Hablar cuida**: turno de 3+ palabras → XP `brainy_talk` (ánimo +0,5); si usó una palabra de hoy → `brainy_word` (comida +0,5).
  Tope diario: 12 XP / 4 XP = como mucho 6 turnos y 4 palabras dan corazones (`XpService::CARE_FOLLOWS_CAP`: sin XP no hay cuidado).
- **Límites** (`config/pet.php` → `talk`): por alumno `W2W_BRAINY_DAILY_TURNS` (20), global `W2W_BRAINY_GLOBAL_DAILY_TURNS` (600) →
  429 «Brainy está cansado, vuelve mañana.». Cuentan en `pets.talk_day/talk_turns` (día de `VOCAB_TIMEZONE`). Nada obligatorio en .env.
- **Memoria**: cada `W2W_BRAINY_MEMORY_EVERY` (4) turnos, una llamada corta guarda ≤ 3 datos (≤ 90 letras) en `pets.memory`, filtrados
  (nada de salud, dinero, direcciones, teléfonos, correos, religión, política…). Se usa como «Last time you told me…». Se borra al reiniciar.
- **Migración nueva (aditiva)**: `2026_12_06_000001_add_brainy_talk_to_pets` (memory TEXT null, talk_day DATE null, talk_turns). Se
  corre sola al publicar → por eso hace falta el OK.
- **App (solo Dart)**: `BrainyRoom` = Brainy grande con su frase en un globo (loader mientras piensa), micro (`MicButton`, icono `mic` ya
  existente), charla debajo con correcciones, UN panel de corazones y UN enlace «Ejercicios para Brainy» (abre lo que más falta) en vez de
  los 4 botones. Lo usan Modo Brainy y la pantalla de Brainy (ya no sale el panel dos veces). «Mi sesión de hoy» empieza la sesión en 1 toque.
- **Web**: lo mismo en `pet.js` (micro, globo, charla, enlace, sesión en 1 toque); la charla se cierra al cambiar de pantalla. pet.js v3,
  app.js v27, caché sw v55.
- **Modelo del agente `w2w`**: el modelo y el modo se guardan en la base de datos del panel (tabla `ai_agents`), no en el código; no la
  pude leer. Según las notas (15/11) es «Solo Claude»; por defecto los agentes nuevos usan `claude-haiku-5-5`. Si estuviera en «local
  primero», el local (qwen3 30B) solo contesta si hay conocimiento aprendido. Comprobar en el panel → IA → Agentes.
- Tests: servidor **408 ✓** (+18: `BrainyTalkTest` 17, `WebAppParityTest` +1); app **232 ✓** (+2 saltados), `flutter analyze` limpio.
- **No probado**: con la IA de verdad (solo con respuestas falsas en tests), en un teléfono real, en la web del iPhone, ni el Android.

## Verbos irregulares por familias (6-dic-2026, unido a main en `c9ae62c`, **PUBLICADO 6-dic**)
- **Contenido** en `config/verbs.php` (se lee con `CoursePack`; el curso es-en no tiene verbos): 8 familias (nombre, patrón,
  truco propio en español, frase de diálogo) y 58 verbos (48 en las tablas + 10 solo para el juego), con pasado y participio
  (inglés de EE. UU.), significado, ejemplo A2–B1 y su traducción. Trampas: bring ≠ «brang» (familia 5), drink ≠ «drought»
  (familia 2), meet → met sin t extra, «I was born» (bear: borne/born).
- **API**: `GET /api/verbs` (familias + lista del juego) y `POST /api/verbs/answer` {verb, family, past | heard | audio}.
  El servidor comprueba la familia y el pasado (escrito, lo que oyó el navegador, o voz puntuada con `PronunciationService`:
  nota ≥ 60 y sin palabra omitida). Bien → XP de la fuente nueva **`verbs`** (3 puntos, tope 60/día; también da merienda a
  Brainy). Mal → «base - pasado - participio» entra en **tus palabras** (como «añadir mi palabra»: source personal, repaso
  mañana, FSRS); si ya estaba, no se toca su calendario. Sin migraciones.
- **Audio**: el de siempre, `GET /api/tts` (audio guardado → Azure → voz local → voz del teléfono/navegador); no se pregenera.
- **Web**: Practicar → «Verbos irregulares» (`public/app/verbs.js?v=1`, `today.js?v=11`, caché `wtw-shell-v55`).
- **App**: Practicar → «Verbos irregulares» (`features/verbs/`, solo Dart, icono ya usado `lightbulb_outline`) → vale un parche de Shorebird.
- Tests: servidor 407 ✓ (`IrregularVerbsTest`, 17); app 226 ✓ (+2 saltados, `verbs_test.dart`), `flutter analyze` limpio.
- **Falta / no probado**: no probado en un teléfono ni en el navegador real; publicar (merge a main) y parche de Shorebird.

## Siguiente tarea de W2W: «Hablar con Brainy» (pedido de un usuario, 3-dic-2026)
Un usuario preguntó si puede interactuar más con Brainy. Hoy Brainy es una mascota que solo reacciona (comer/jugar/limpiar/medicina) y la práctica de conversación (`POST /api/conversation`) es otra pantalla.
Reynaldo eligió (3-dic) hacer esto cuando termine el trabajo actual de Brainy (regla: una app a la vez):
- **Idea elegida (3): hablar con Brainy** — unir la conversación con la mascota: charla en inglés con Brainy, que recuerda lo aprendido y corrige con cariño. Voz Azure F0 (local de respaldo), Whisper para oír.
- Extras posibles: (1) Brainy dice frases cortas según su estado; (2) Brainy repasa tus palabras preguntando; (4) memoria por usuario («last time you told me…»).
- Cuidado: límite diario por usuario (el modelo local 30B calienta la PC; llegó a 95 °C el 3-dic) y que todo pase por la pasarela/Brainy (una sola IA).

## Pronunciación local (6-dic-2026, PUBLICADA el 6-dic-2026)
**En producción** (commit `1d2b878`, publicado 11:30; Brainy publicado antes, commit `21b86cc`). Nota de pronunciación gratis en la PC cuando Azure no puede: Azure sigue **primero**.
- `PronunciationService::assess` prueba en el orden de `PRONUNCIATION_ORDER` (por defecto `azure,local`): Azure; si no
  hay clave, 401/403/429, caída, cortacircuitos abierto o cualquier error → **Brainy** (`App\Services\BrainyPronunciation`,
  puerta `POST 127.0.0.1:8191/task`, tarea `brainy.pronunciation`, secreto en `~/.config/brainy/service.secret`, nunca en .env).
  Si Brainy tampoco (apagado, sin la tarea = 404, ocupado, error) → lo de siempre: 503 «no disponible» (o 502 si Azure dio
  un error raro). Brainy caído se recuerda 60 s (los siguientes alumnos no esperan).
- Mismo JSON para la app: `recognized` vacío (Brainy no escribe palabras), `scores`, `words` con fonemas pasados al IPA de
  Azure (iː→i, ɐ→ə, ɜː→ɝ, ɑːɹ→ɑ+ɹ…). Solo cursos en inglés. `enabled()` ahora es «Azure o Brainy configurado».
  `lastProvider()` dice quién puntuó (solo interno; uso en `ai_usage` como `brainy/assess`).
- Sin migraciones. `.env`: nada obligatorio (valores por defecto). Apagar lo local: `PRONUNCIATION_ORDER=azure`.
- Tests: `PronunciationLocalFallbackTest` (15). Servidor 390 ✓ (antes 375).
- Calidad (Brainy `eval/results/2026-12-06-pronunciation.md`, voces sintéticas): detecta bien QUÉ palabra falló
  (17/18) y las omitidas (40/40); la nota de la frase con una sola palabra mal queda alta (~84); sin prosodia.
  No comparado con alumnos reales ni con notas de Azure (W2W no guarda audios).
- **Publicado:** Azure sigue primero; Brainy solo entra cuando Azure falla (respaldo). El .env de producción NO tiene
  `PRONUNCIATION_ORDER` (vale el defecto `azure,local`). Forzar lo local (para probarlo): `PRONUNCIATION_ORDER=local`;
  apagar lo local: `PRONUNCIATION_ORDER=azure` (en el .env de `~/apps/word-to-word`, siempre con OK de Reynaldo).
  Prueba al publicar: Brainy con un WAV sintético «I like this ship» → nota 98 en 1,5 s; W2W responde 200 en `/app/` y `/up`.
  Ver uso: líneas `task brainy.pronunciation` en `~/logs/huergalabs/brainy.log`.
- **Falta / no probado**: grabaciones reales de alumnos (teléfono y web); comparar notas con Azure en las mismas grabaciones;
  el camino W2W → Brainy en producción con un alumno real (Azure no falló durante la publicación).

## (Plan original de la pronunciación local, ya hecho arriba)
Hoy la nota de pronunciación solo la da Azure (clave rechazada → «no disponible»). Plan para hacerla local y gratis en la PC:
- **Modelo**: wav2vec2 de fonemas (CTC). Candidatos: `facebook/wav2vec2-lv-60-espeak-cv-ft` (fonemas IPA de eSpeak, Apache-2.0,
  ~1,2 GB, el mismo juego de fonemas que ya usa Piper) o `facebook/wav2vec2-xlsr-53-espeak-cv-ft` (Apache-2.0, multilingüe).
  Alternativa ligera: Whisper (ya está) + alineado forzado con eSpeak para palabras, menos fino.
- **Cómo**: la frase esperada → fonemas con eSpeak/phonemizer; el audio → fonemas reconocidos; alinear (distancia de edición) →
  nota 0–100 por palabra y por fonema (GOP), con las mismas claves de respuesta que Azure (`AccuracyScore`, palabras con error).
- **CPU**: ~0,3–0,6 s por frase de 3–5 s en esta CPU (modelo de 300 M parámetros; estimado, hay que medir), ~1,5 GB de RAM.
  Se puede poner dentro de `brainy-tts` o como servicio aparte en 127.0.0.1.
- **Calidad esperada**: buena para decir «esta palabra/fonema está mal» y para dar nota; peor que Azure en fluidez/prosodia
  (Azure tiene modelos entrenados con notas humanas). Probar con 20–30 grabaciones reales y comparar con las notas de Azure guardadas.

## Funciones hechas (recientes)
- (03/12, noche) **Azure primero otra vez (F0 gratis)**. Azure Speech volvió (suscripción Pay-As-You-Go, recurso `w2w-speech` en
  plan **F0 gratis**, alerta de gasto de **$1**). Orden de voces en `TtsService`:
  1) **audio ya guardado de cualquier voz** (Azure, Brainy o Kokoro): no se vuelve a pedir a Azure → no gasta cuota;
  2) **Azure** (si hay clave y el cortacircuitos está cerrado); 3) **Brainy** (`W2W_TTS_VOICE`, `en_male`; se puede poner
  `en_kokoro_m`, ya instalada en brainy-tts); 4) **Kokoro** (`KOKORO_URL`); 5) 503 `{fallback:"device"}` (voz del teléfono).
  **Cuota F0**: 429 (demasiadas peticiones) → pausa de 1 min; 403 con «quota» (cuota gratis agotada) → pausa **hasta la próxima
  hora en punto** (mínimo 5 min); en los dos casos pasa a la voz local al momento y se anota **una sola vez** (aviso, no error).
  Un 403 sin «quota» sigue siendo «clave rechazada» (error, 10 min). `speech:status` dice «cuota gratis agotada» si pasa.
  Oír (STT) y la nota de pronunciación usan el mismo cortacircuitos (tests nuevos de 429/403).
  **Volver a la voz local primero**: poner `TTS_AZURE_FIRST=false` en el `.env` de `~/apps/word-to-word` (Azure queda de reserva);
  sin Azure del todo: vaciar `AZURE_SPEECH_KEY` (también apaga la nota de pronunciación).
  Ojo: las frases que ya se guardaron con Brainy hoy siguen sonando con Brainy (para rehacerlas con Azure:
  `tts:purge --provider=brainy --voice=en_male`).
- (03/12, noche) **Voz inglesa por defecto = `en_male`** (Piper john). La voz `en_female` (kristin) decía mal palabras sueltas
  (Whisper: sit → «Setsen», bring → «With the»). Prueba con 44 palabras sueltas (Whisper): en_female 26/44 → 37/44 y en_male
  30/42 → 33/42 con el arreglo nuevo de brainy-tts (punto final + 0,25 s de silencio en textos ingleses de 1–2 palabras).
  **Caché**: cada audio nuevo lleva al lado `<hash>.json` (proveedor, voz, idioma, velocidad, fecha; nunca el texto); las claves
  llevan proveedor + voz, así cambiar de voz nunca sirve un audio viejo. `tts:prune` borra también el .json.
  **Nuevo comando** `php artisan tts:purge --provider=brainy --voice=en_female [--since="2026-12-03T19:35-05:00"] [--dry-run]`:
  borra solo los audios de esa voz (los antiguos sin .json se identifican rehaciendo su nombre exacto con las palabras de W2W;
  Azure nunca se toca). Ejecutado en producción: **19 audios de en_female borrados** (115 KB), 1.008 se quedan (1.007 de Azure
  + 1 frase de Brainy que no se pudo probar de qué voz era; las frases sí suenan bien). Tests 362 ✓. Commit `6a763da`.
  Ojo: la app/web guarda el audio 30 días (`Cache-Control`), así que quien ya oyó una palabra con en_female (solo pruebas del
  03/12, 19:37–19:47) puede seguir oyéndola en ese aparato hasta borrar la caché.
- (03/12) **Voz inglesa local, gasto cero** (opción B de Reynaldo: sin Azure; «una sola Brainy»). `TtsService` pide primero al
  servidor de voz de Brainy (`brainy-tts`, 127.0.0.1:8190): voz `en_female` (Piper en_US-kristin-medium) para inglés y `fast`
  (la de Brainy, es-MX) para español; en mp3. Orden: Brainy → Kokoro (si hay `KOKORO_URL`) → Azure (si la clave funciona;
  cortacircuitos igual) → 503 `{fallback:"device"}`. Velocidad como Azure: idioma que se aprende 0,95 (lento 0,7), el del alumno
  1,0 (lento 0,8). Caché igual (`storage/app/tts`, `tts:prune`). `.env` (opcional, ya tiene valores por defecto):
  `BRAINY_TTS_URL` (vacío = apagado), `W2W_TTS_VOICE` (`en_female`/`en_male`), `W2W_TTS_VOICE_ES`. Nunca se usa una voz clonada.
  Ajustes → comparar voces: «kokoro» ahora significa «voz local» (Brainy o Kokoro); acepta también `provider=brainy`.
  Test `TtsBrainyTest` (+8; servidor 357 ✓). El texto de error de esa prueba en la web aún habla de «tts-local» del Mac (cosmético).
  **Sigue dependiendo de Azure: la nota de pronunciación** (con respaldo local de Brainy desde el 6-dic: ver «Pronunciación local»).
- (03/12) **Azure Speech rechaza la clave (401) desde las 11:57**: antes cada frase daba 502. Ahora (`AzureSpeech`, «cortacircuitos»):
  tras un 401/403 no se llama a Azure en 10 min (5xx/429/sin respuesta: 1 min) y se anota **una** línea cada 10 min
  («Azure Speech: clave rechazada (401)», nivel error para que salga en el panel). **Voz**: frases ya guardadas siguen sonando;
  las nuevas → Kokoro si está encendido, si no 503 `{fallback:"device"}` (web: voz del navegador; app: sin voz, el texto queda).
  **Voz a texto** → Whisper local. **Nota de pronunciación** (solo Azure) → 503 «La evaluación de pronunciación no está disponible
  ahora mismo. Puedes seguir con el ejercicio.» (la app sigue sola en mini-taller y shadowing). `php artisan speech:status [--probe]`.
  **Falta (Reynaldo)**: renovar la clave en Azure y ponerla en `.env`. Idea: voz inglesa Piper (~60 MB) en la PC para no depender de Azure.
- (03/12) **IA solo por la pasarela del panel** (paso 1 de «una sola Brainy»): `ClaudeService` ya no llama a Anthropic directo
  (antes, si el panel fallaba, usaba `ANTHROPIC_API_KEY` **sin tope diario**). Si el panel falla, sale el mensaje de siempre
  («La IA no respondió…»). Los lotes de noche reintentan 1 vez solo con error 5xx (nunca con 429). `i18n:translate` manda los
  textos en grupos que caben en los 8.000 caracteres del panel. **Describir foto** ya fallaba con el panel (no acepta imágenes)
  y ahora falla limpio con 502: falta un camino con visión (pendiente). `ANTHROPIC_API_KEY`/`ANTHROPIC_MODEL` del `.env` ya no se usan.
- (03/12) **Versión 1.0.15 (17)** compilada: `shorebird release android --flutter-version=3.47.9` (en el iMac por SSH hace falta
  `ANDROID_HOME=/Volumes/iMac/Users/rhuerga/Library/Android/sdk`; Shorebird ya está en 1.6.152, cuyo Flutter por defecto es 3.50.1,
  por eso se fija 3.47.9). `appVersion` de `lib/core/config/env.dart` también cambia (un test lo exige). App 221 tests ✓ (+2 saltados).
- (03/12) **Aviso de Play «pantalla de borde a borde» (Android 15)**: la app ya se dibuja detrás de la barra de estado y de la
  barra de gestos/navegación en **todas** las versiones de Android (antes solo en Android 15+, donde es obligatorio al apuntar a
  SDK 35/36). **Nativo**: `MainActivity.onCreate` llama a `WindowCompat.enableEdgeToEdge(window)` (lo que pide Play; FlutterActivity
  no es ComponentActivity, por eso la versión de androidx.core) y `build.gradle.kts` añade `androidx.core:core-ktx:1.17.0`.
  **Dart**: `core/theme/system_bars.dart` (`SystemBars.setUp()` en `main`: `SystemUiMode.edgeToEdge`, barras transparentes, iconos
  oscuros; `SystemBars.light` en pantallas oscuras: nacimiento de Brainy, barra de manos libres, narración). Botones de abajo
  (`bottomPad`, `FeedbackBar`) suman la altura de la barra de gestos; las listas sin barra (`StepPage`, Tus palabras, Brainy) llevan
  ese espacio al final; con manos libres la barra azul ya lo cubre; la hoja «¿A qué te dedicas?» también. Test `edge_to_edge_test.dart`.
  **Necesita versión nueva en Play (1.0.15)**: el aviso solo se va con un bundle nuevo y el cambio nativo no viaja en un parche.
  La parte Dart sola sí se podría mandar como parche de Shorebird, pero sin la parte nativa no quita el aviso.
- (21/11) **Por qué hoy no hay palabras nuevas** (Metodología (a)): `/session/today` manda `new_pause_at`; la web (Hoy clásico:
  «nuevas en pausa» y una nota) y la app (bajo «En la sesión») dicen «Hoy no hay palabras nuevas: tienes N repasos atrasados. Cuando
  bajen de 21, vuelven las nuevas.». En Modo Brainy (web) no sale. Commit `53a1ca7`, **parche 34**, `today.js?v=10`, caché v54.
- (21/11) **API sin sesión → 401 en JSON** (antes 500 «Route [login] not defined» sin cabecera Accept): `redirectGuestsTo` en
  `bootstrap/app.php`. Comprobado en vivo (401). Test en `SecurityRulesTest`.
- (21/11) **APK suelta** en iCloud (`W2W-1.0.14.apk`, código de hoy). Firmada con la clave de subida, no la de Play: no se instala
  encima de la versión de Play (hay que desinstalar antes) y **no recibe parches de Shorebird**. Se compila con el Flutter de
  Shorebird (`~/.shorebird/bin/cache/flutter/*/bin/flutter build apk --release`); el Flutter normal falla en el hook de `objective_c`
  (si pasa, borrar `mobile/.dart_tool/hooks_runner`).
- (20/11) **La web ya tiene lo mismo que la app** (pedido por Reynaldo: «Todo, Brainy completo»). Comparación hecha con un inventario
  de las dos (la web ya tenía MÁS: conversación libre, foto, chat, taller completo, recuperar contraseña). Lo que faltaba, hecho en 3 commits:
  1. `af4cce6` **Ajustes → «Qué aprendes»** (curso, solo si hay 2+) y **«Tu trabajo»** (profesión + para qué), tarjeta «¿A qué te dedicas?»
     en Hoy (`account.js`); **mini-taller de la palabra** en «errores para repasar», también por voz, con interruptor en Ajustes
     (`worddrill.js`, mismos umbrales que la app 60/70/2); **manos libres de errores aguanta un error suelto** (antes saltaba el error).
  2. `a691aea` **Brainy en la web**: `pet-draw.js` (dibujo y animaciones en canvas, portado por un agente: mismo cerebro de 680 neuronas,
     etapas, ánimos, formas, colores, nacimiento de 7 s) y `pet.js` (tarjeta en Hoy, pantalla de Brainy, Modo Brainy, botones de cuidado
     que abren el ejercicio, nacimiento con nombre y color, Ajustes → Brainy, experimento A/B como la app). Modo Brainy se guarda en el navegador.
  3. `896ff0a` **Avisos de Brainy en la web** por push del servidor: migración aditiva aprobada (`pets.web_alerts`, `web_alerted_at`,
     `web_alerts_today`; copia en `~/Backups/w2w/database-2026-11-20-antes-avisos-brainy-web.sqlite`) — **aplicada a mano el 20/11 21:40** (la publicación automática no migra los commits hechos en el Mac), `PUT /pet/alerts`, tarea `pet:alerts`
     cada 5 min (nunca 21:00–8:30, máx. 2/día, 3 h de separación, uno por ausencia). Interruptor solo con Modo Brainy.
  Tests: servidor 336 ✓ (+13: `WebAppParityTest`, `PetWebAlertsTest`). Probado en Chrome sin pantalla con la **demo** (sin errores de JS;
  capturas revisadas). La cuenta de pruebas no se pudo usar (el sistema de permisos no dejó crearle un acceso). **No probado en iPhone/Safari.**
- (20/11) **Correos «No se publicó: word-to-word»: arreglado** (`39a0dcc`). La publicación automática del panel prueba la app en una
  copia recién sacada de git, y `mobile/test/fonts/*.ttf` estaba en `.gitignore`: sin fuentes fallaban los tests de pantalla (15–26
  fallos) en CADA push desde el 19/11, y la marca de «publicado» se había quedado en `75df917`. Las fuentes (3 MB, licencia OFL) ya
  van en git. Comprobado: `hq:auto-deploy` → «Publicado 39a0dcc», 202 tests en la copia limpia.
- (20/11) **Web · «Revisa tu correo»**: al pedir el enlace de contraseña la pantalla de entrar se quedaba igual (solo una línea verde).
  Ahora cambia a una pantalla propia (sobre, a qué correo, «no hay ningún código que escribir», 60 min, spam, «Enviar otra vez»).
  El texto de ayuda decía 8 caracteres y son 10 con letras y números: corregido, y el campo lo exige al crear contraseña (entrar
  sigue aceptando las antiguas de 8). `app.js?v=23`, caché `wtw-shell-v49`, `WebAuthScreenTest`. Probado en Chrome sin pantalla.
  La cuenta de pruebas (id 2) pasó a `test@huergalabs.dev` y está en el curso de español; **tenía la contraseña por defecto de
  Laravel: Reynaldo debe cambiarla con «¿Olvidaste tu contraseña?»**. Sigue pendiente «Olvidé mi contraseña» en la app Android.
- (19/11) **Avisos de Brainy** (`dbafc6f`, **parche 28**): servidor `PetCare::state` → `care.alerts` = [{kind: hungry|bored, at}]
  (cuándo bajará cada barra a 1 corazón, saltando la noche; vacío si hiberna o está malita; sin migración). App:
  `core/services/brainy_alerts.dart` (`BrainyAlerts.plan`, ajuste `brainy_alerts`, `brainyAlertsSyncProvider` en `home_shell`),
  `ReminderService.syncBrainy` (canal Android `brainy_alerts`, ids 200–201; el recordatorio diario ya solo borra los suyos, 100–109).
  +2 tests servidor (285), +11 app (202).
- (19/11) **Prueba de micrófono en la web: `/prueba-micro`** (https://w2w.huergalabs.dev/prueba-micro). Para saber si un micrófono (el del carro por Bluetooth, audífonos…) sirve para practicar hablando. Graba 3 s de silencio + 7 s leyendo una frase y lo analiza **en el navegador** (no se envía ni se guarda nada en el servidor; la CSP no deja hacer peticiones): voz frente al ruido, hasta dónde llegan los agudos, distorsión y cortes; da nota Bueno/Regular/Malo, deja escucharse, guarda las pruebas en el teléfono para comparar y «Copiar resultados». Pública, sin cuenta, `noindex`, sin enlace desde la app. Archivos: `MicTestController`, `resources/views/mic-test.blade.php`, `public/mic-test.js`, `public/mic-test.css`; test `MicTestPageTest`. Servidor 283 tests. Probado: las cuentas con voz sintetizada (banda completa, tipo llamada, con ruido) y el flujo entero en Chrome con micrófono simulado. **No probado: en un iPhone/Android real ni con un carro.**
- (19/11) **Brainy: nacimiento nuevo** (pedido por Reynaldo: «en HD»). Commit `395a38f`, **parche 27**, iPhone reinstalado. Las 680 neuronas llegan en remolino cada una a su sitio del cerebro, se conectan y laten; tras el estallido el cuerpo sale de detrás de la cúpula, crece la antena, se enciende la chispa, abre los ojos y da un saltito. Vibración suave en cada golpe (no si se salta ni con «Reducir movimiento»). Dura 7 s; tocar la adelanta. Los tiempos están en `BirthTimeline` (pet_birth.dart) y la pose en `PetBirthPose` (pet_figure.dart). Decidido: se mejora en código, no con video ni Blender (un video sería archivo nuevo = versión de Play, y no encajaría con la mascota real). Sin sonido por ahora (exige versión nueva). Video de muestra: `~/Desktop/Brainy-pruebas/17-nacimiento-nuevo-HD.mp4`. App 191 tests. **No probado en teléfono real** (fluidez y vibración).
- (19/11) **Brainy: personaje nuevo** (elegido por Reynaldo tras muchas pruebas; para todos los alumnos). Commit `462b5b0`, **parche 26**
  (dry-run «No issues detected»), iPhone Air reinstalado (19/11).
  **Dibujo** (`pet_figure.dart`, misma API `PetFigure`/`PetPainter`: la tarjeta de Hoy, la pantalla de Brainy, el Modo Brainy y el
  nacimiento lo usan sin cambios): cuerpo del color elegido con degradado, ojos grandes con brillo, brazos, pies, antena con la chispa
  y una cúpula de cristal con el cerebro. Pensado en una hoja de 400 × 420 y escalado. Conserva TODO lo de antes: 5 etapas (nace
  pequeña y con ojos cerrados; brazos y pies desde «Aprendiz»; voz desde «Voz»; aura en la última), estados (hambre, aburrida,
  desorden, malita, dormida) y formas adultas (orejas, voz doble, gafas, estrella). Ya no tiene el brote verde.
  **Cerebro** (`pet_cloud.dart` → `BrainCloud`): nube de 680 neuronas en 3D vista desde un ángulo fijo (la receta del cerebro del
  panel, misma semilla) con sus conexiones. **Nace con todas las neuronas BLANCAS**; cada una tiene un umbral fijo y se enciende
  con el color de su zona cuando el nivel de esa zona lo supera (`PetPainter.regionOf`: camino, memoria, hábito, palabras, conexiones
  → regiones 0–4; niveles de `GET /api/pet`, sin cambios en el servidor). `BrainSignals`: 30 señales (12 en figuras pequeñas) que
  viajan de neurona en neurona; no gira. Se dibuja con `drawRawPoints` (pocas llamadas por cuadro). Con «Reducir movimiento», quieta.
  **Color:** `pets.color` (migración solo aditiva, **aplicada el 19/11**; copia en
  `~/Backups/w2w/database-2026-11-19-antes-color-mascota.sqlite`), lista fija `PetService::COLORS` = blue, purple, pink, coral, orange,
  green, teal (la misma en `BrainyColors.choices`; un test de la app la compara). `PUT /api/pet/color` (throttle 20/min; `null` = neutro).
  Sin elegir, la mascota es **gris neutro** (también las de alumnos de antes). Se elige en el nacimiento (paso 2, tras el nombre:
  `PetColorPicker`, cambia al momento) y en Ajustes → Brainy → «Color de tu mascota» (`PetColorDialog`).
  +4 tests servidor, +8 app. Revisado en una hoja con todos los estados y en capturas del nacimiento
  (`~/Desktop/Brainy-pruebas/15…` y `16…`); **no probado en un teléfono real** (fluidez, batería).
  Descartado en el camino (está en el historial de git, archivo `brainy_character.dart`): cerebro dibujado con surcos, cerebro 3D
  fiel al panel, cerebro como cabeza, personaje que gira 360° y las dos piezas separadas.
- (19/11) **Nacimiento de Brainy, segunda versión** (a Reynaldo la primera le pareció «vaga»): cielo con estrellas que parpadean,
  34 neuronas de colores que llegan en espiral y hacen crecer la chispa, tres latidos con anillos, estallido (destello, onda y chispas)
  y la mascota aparece con un rebote y destellos alrededor. 6,2 s; `_BirthPainter` y `_SkyPainter` en `pet_birth.dart` (todo con
  `CustomPainter`, números «al azar» fijos). Commit `ba72d6e`, **parche 25**, iPhone Air reinstalado. Revisada en un GIF hecho cuadro
  a cuadro; **no vista en un teléfono real**. Si aún se queda corta: opción Lottie o Rive (ver Decisiones).
- (19/11) **Brainy nace, le pones nombre y te avisa con su voz** (idea de Reynaldo; **para todos los alumnos**, no solo el grupo
  «brainy» del experimento). Commit `9c05cf1`, **parche 24** (dry-run «No issues detected»), iPhone Air reinstalado (19/11).
  **Servidor:** `pets.name` y `pets.welcomed_at` (migración solo aditiva, **aplicada el 19/11**; copia en
  `~/Backups/w2w/database-2026-11-19-antes-nombre-mascota.sqlite`). `GET /api/pet` añade `named` y `welcomed`; `PUT /api/pet/name`
  (throttle 10/min) guarda el nombre (2–20 letras, números, espacios, `-` y `'`; `PetService::NAME_RULE`) o, con `null`, apunta «luego».
  «Brainy» como nombre = volver al de siempre. Reiniciar progreso borra la mascota: vuelve a nacer.
  **App:** `pet_birth.dart` → `PetBirthPage`, a pantalla completa y **una sola vez** (la lanza `home_shell.dart` cuando
  `pet.welcomed == false`): una chispa aparece y late, un destello, y la mascota crece desde ella (4,2 s; tocar la adelanta; con
  «Reducir movimiento» sale ya formada). Pregunta «¿Cómo me quieres llamar?»; con nombre dice «¡Me llamo X! Tengo hambre de palabras.
  ¿Me enseñas la primera?» y «Empezar» cierra (vuelve a Hoy; **no abre el ejercicio directamente**). «Luego» = se queda como Brainy.
  Alumnos de antes (mascota ya crecida): misma animación con «¡Hola! Soy tu mascota.». Ajustes → Brainy → «Nombre de tu mascota»
  (`PetNameDialog`). Con servidor viejo no sale nada. **Avisos:** `ReminderService.messages(nombre)`: el recordatorio diario local lo
  dice la mascota («Luna tiene hambre de palabras»…), 4 textos sin culpa (hay test); sigue siendo UN aviso al día a la hora elegida.
  El aviso por web push (iPhone en la web) no cambió: la web no tiene Brainy. +8 tests servidor (`PetNameTest`), +16 app
  (`pet_birth_test.dart`). Revisado en imágenes de 4 momentos de la animación; **no probado en un teléfono real**.
- (19/11) **Ritmo de estudio** (tras revisar la metodología): (1) **Freno de palabras nuevas**: con MÁS de 20 repasos atrasados
  (`vocab.new_pause_reviews`, `VOCAB_NEW_PAUSE_REVIEWS`; 0 = sin freno) `SrsService::queue` no ofrece palabras nuevas hasta ponerse al
  día; `/api/today` y `/api/session/today` añaden `new_paused` y `reviews_due`. Brainy «Comer» manda a repasar. (2) **Reaprender el
  mismo día**: «Olvidé» deja la palabra pendiente para HOY (al final de la cola) en vez de mañana (`vocab.relearn_same_day`,
  `VOCAB_RELEARN_SAME_DAY=false` vuelve a mañana); acertarla el mismo día no sube la estabilidad FSRS. Web y app: el botón dice «hoy
  otra vez» (`days(0)`); `app.js` v22, caché del SW **v48**. Commit `97fed3b`, **parche 23**, iPhone Air reinstalado (19/11).
  +9 tests servidor (`StudyPacingTest`), +1 app. Efecto inmediato: la cuenta de Reynaldo (35 repasos atrasados) no recibe palabras
  nuevas hasta bajar a 20. **No probado en un teléfono real.**
- (19/11) **Android: opción «Micrófono de los audífonos»** (Ajustes → Audífonos), **apagada por defecto**. Encendida, la grabación
  usa el micrófono de los audífonos Bluetooth (`AndroidRecordConfig(manageBluetooth: true)`: los pone en modo llamada mientras grabas)
  para practicar con el teléfono guardado; a cambio la voz de la app suena con calidad de llamada y algunos audífonos quitan la
  cancelación de ruido. Apagada, todo como siempre. Sin audífonos la tarjeta sale apagada y en gris (la preferencia no se toca).
  `AppAudio.headsetMic()`, `headsetMicProvider`, `HeadsetMicCard`; +5 tests (`headset_mic_card_test.dart`). Sin permisos nuevos (la 1.0.14
  ya trae `BLUETOOTH_CONNECT` y `MODIFY_AUDIO_SETTINGS`) ni iconos. Commit `47860b4`, **parche 22** (dry-run «No issues detected»).
  **No probado en un teléfono real**: falta ver si cada marca cambia de modo a tiempo (puede perderse el principio de la frase).
- (19/11) **iPhone: «Micrófono de los AirPods» ya no sale activado sin audífonos** (Ajustes). Era solo la tarjeta: pintaba la
  preferencia guardada (encendida por defecto) sin mirar si había audífonos, y decía «Te oye por los AirPods». Ahora, sin audífonos
  (`headphonesProvider` = null), el interruptor sale apagado y en gris con «No hay audífonos conectados: ahora te oye el micrófono del
  iPhone…»; la preferencia no se toca y vuelve a verse al conectarlos. La grabación no cambió. `AirPodsMicCard` (antes privada) en
  `settings_page.dart`, +5 tests (`airpods_mic_card_test.dart`). La tarjeta solo existe en iPhone: **sin parche de Android**;
  iPhone Air reinstalado (19/11). No probado en el teléfono con y sin AirPods.
- (19/11) **Experimento A/B del Modo Brainy** — hecho y **APAGADO** (lo enciende Reynaldo en el `.env`). Commit `3d7cb3e`, **parche 21**
  (dry-run «No issues detected»). Tabla nueva `experiment_participants` (migración solo aditiva, **aplicada el 19/11**; copia previa en
  `~/Backups/w2w/database-2026-11-19-antes-experimento.sqlite`).
  **Grupos:** `BrainyExperiment::groupOf(id)` = `crc32("brainy-ab:" . id) % 2` → 1 = `brainy` (Modo Brainy encendido por defecto),
  0 = `control` (apagado, como hoy). En marcha solo si `BRAINY_AB_ENABLED=true` y `BRAINY_AB_START=AAAA-MM-DD` ya llegó
  (`config/experiments.php`). No entran la demo ni los ids de `BRAINY_AB_EXCLUDE_IDS` (por defecto `1`, la cuenta de Reynaldo).
  `GET /api/me` añade `brainy_default`: `true` / `false`, o `null` si no hay experimento. Con los usuarios de hoy: 5, 7 y 10 → brainy;
  2 y 40 → control; 1 excluido.
  **App:** `brainy_mode_setting.dart` — si el alumno nunca tocó el interruptor vale `brainy_default`; si lo tocó, manda su elección
  para siempre (en el teléfono solo hay algo guardado cuando lo tocó: eso es «lo cambió a mano»). `features/experiments/data/
  brainy_experiment.dart` informa con `POST /api/experiments/brainy` (`mode`, `changed`, `opened`; throttle 30/min) al entrar, al
  cambiar el modo y al abrir Brainy; si falla se ignora. Sin experimento (`null`) la app no envía nada y queda como antes.
  **Servidor:** guarda por alumno grupo, modo real, si lo cambió y cuándo, aperturas y botones de cuidado (`POST /api/pet/{acción}`).
  **Informe:** `php artisan experiments:report brainy` (`--json`) y bloque `experiments.brainy` en `metrics:snapshot`.
  +14 tests servidor (`BrainyExperimentTest`), +13 app (`brainy_experiment_test.dart`). **No probado en un teléfono real** ni con el
  experimento encendido en producción. **iPhone Air reinstalado (19/11)** con sugerencias y experimento.
- (19/11) **Sugerencias de usuarios** (servidor + web + app) y **página de apoyo voluntario** (solo web). Commit `e48c5bb`, **parche 20**
  (dry-run «No issues detected»).
  **Sugerencias:** tabla nueva `suggestions` (migración solo aditiva, **aplicada el 19/11**; copia previa en
  `~/Backups/w2w/database-2026-11-19-antes-sugerencias.sqlite`). `POST /api/suggestions` (`SuggestionController`): con sesión,
  `throttle:5,10`, tope de 10 al día por alumno y 500 entre todos (`Suggestion::DAILY_*`), `type` idea|bug|other y `platform`
  android|ios|web con lista fija, mensaje de 5 a 2000 letras, `user_id` y `status` siempre puestos por el servidor; la demo recibe 403.
  Se borran con la cuenta; «Reiniciar progreso» no las toca. `metrics:snapshot` añade el bloque `suggestions`
  (`new`, `new_by_type`, `last_7d`, `total`; solo cifras, nunca el texto). **Web:** «💡 Enviar sugerencia» en Ajustes
  (`public/app/feedback.js`, botones con `data-fb`, sin `onclick=`); `app.js` v21, caché del SW **v47**. **App:** Ajustes → «Tu opinión»
  → «Enviar sugerencia» (`features/feedback/`), envía sola la versión (`appVersion` en `core/config/env.dart`; un test avisa si no
  coincide con `pubspec.yaml`), la plataforma y la pantalla. Emoji en vez de icono nuevo. Al final de Ajustes: «W2W 1.0.14 · huergalabs.dev».
  **Apoyo:** `/apoyo` («☕ Apoya mi desarrollo con un café», es/en, `SupportController` + `resources/views/apoyo.blade.php`), sin scripts y
  con CSP propia. Datos del `.env`: `SUPPORT_ZELLE` y `SUPPORT_PAYPAL_URL` (solo https de paypal.me / paypal.com). **Hoy están vacíos:
  la página da 404 y el enlace no sale** hasta que Reynaldo los ponga. El enlace solo está en la web (Ajustes); un test del servidor y
  otro de la app fallan si la app Flutter menciona /apoyo, PayPal o Zelle. +15 tests servidor (`SuggestionTest`, `SupportPageTest`),
  +7 app (`feedback_test.dart`). Probado en Chrome sin pantalla contra un servidor de prueba (enviar sugerencia y ver /apoyo a 390 px);
  **no probado en un teléfono real**. iPhone Air reinstalado el 19/11.
- (18/11) **Brainy: cuidados tipo mascota virtual + Modo Brainy** (Pasos 6a+ y 6a++ de `~/Code/brain/HANDOFF.md`; solo en la app).
  **Servidor:** tabla nueva `pets` (migración solo aditiva, **aplicada el 18/11**; copia previa en
  `~/Backups/w2w/database-2026-11-18-antes-mascota.sqlite`). `PetCare` lleva 4 barras de 0–4 corazones: **comida** (palabra nueva +1,
  repaso +¼; pierde 1 cada 6 h despierta), **ánimo** (Oído, hablar, sonidos; pierde 1 cada 8 h), **limpieza** (no se guarda: son los
  repasos y errores pendientes; 0 / ≤5 / ≤15 / ≤30 / más → 4…0) y **salud** (enferma tras un día con hambre a cero o con el desorden a
  tope; se cura con el taller de un sonido o quitando la causa). De 22:00 a 07:00 duerme y no baja nada. **Nunca muere**: a los 5 días
  sin cuidados hiberna y despierta con el primer ejercicio. Los cuidados suben **solo al estudiar de verdad** (gancho en
  `XpService::add` → `petCare`), nunca por pulsar un botón. `GET /api/pet` añade el bloque `care`; `POST /api/pet/{feed|play|clean|medicine}`
  (lista fija) dice qué ejercicio toca. **La etapa ya nunca baja** (`stage_max`), se guarda su historia y su forma adulta según lo que
  más practicas (parlanchina / orejona / sabia / equilibrada, se fija al llegar a la última etapa). Reiniciar progreso o borrar la
  cuenta borra la mascota. Si la tabla fallara, los puntos y la mascota siguen (sin barras). Todo ajustable en `config/pet.php` → `care`.
  **App:** `pet_care_panel.dart` (barras de corazones dibujadas, botones Comer / Jugar / Limpiar / Medicina que abren los ejercicios de
  siempre: palabras nuevas, Oído, repasos, un sonido), `pet_actions.dart`, caras según el ánimo, globo con inglés fácil y «gracias» al
  volver, formas adultas e historia en la pantalla de Brainy. **Modo Brainy**: interruptor en Ajustes → Brainy, **apagado por defecto**,
  guardado en el teléfono (`brainy_mode_setting.dart`); encendido, la pestaña Hoy es Brainy (`pet_home.dart`) y «Mi sesión de hoy» abre
  la pantalla de siempre (`/today-classic`). Con servidor viejo o sin mascota sale Hoy normal. Sin imágenes ni iconos nuevos (los
  botones usan emoji, que es texto). Commit `1f8598d`, **parche 19** (dry-run «No issues detected»), **iPhone Air reinstalado (18/11)**.
  +18 tests servidor (`PetCareTest`), +23 app (`pet_care_test.dart`). Dibujo revisado en imágenes, **no en un teléfono real**.
- (18/11) **Brainy, la mascota que aprende lo que tú aprendes** (Paso 6a de `~/Code/brain/HANDOFF.md`; solo en la app, la web no la tiene).
  **Servidor:** `GET /api/pet` (`PetController`, `PetService`, `config/pet.php`), solo lectura y **sin tablas nuevas**: calcula con lo que
  ya hay. Puntos = palabras aprendidas ×1 + palabras bien recordadas ×2 (stability FSRS ≥ 21 días; las de antes de FSRS, por su nivel)
  + unidades del Camino ×8 + racha (tope 30). Cinco etapas por puntos (0, 15, 60, 180, 450): Chispa, Brote, Aprendiz, Voz, Mente
  brillante. Cada cosa enciende una zona del cerebro (palabras /300, memoria /150, Camino /12, hábito /30; «conexiones» = la media).
  **App:** `features/pet/` — tarjeta en Hoy (debajo de «Tus palabras») y pantalla `/pet`. Dibujada con `CustomPainter` (`pet_figure.dart`;
  el cerebro de neuronas es el del icono de Brainy portado a Dart, `pet_brain.dart`): **sin imágenes ni iconos nuevos**. Crece con la
  etapa (ojos, brote, brazos, voz, brillo), respira, parpadea y laten sus neuronas; con «Reducir movimiento» se queda quieta. Se
  refresca al terminar una sesión. Servidor viejo, error o sin datos → la tarjeta no sale y todo sigue igual; sin conexión enseña la
  última vista. Textos es/en en `lang/en.json` y `strings_en.dart`. Commit `826aa7f`, **parche 18** (dry-run «No issues detected»), **iPhone Air reinstalado (18/11)**.
  +8 tests servidor (`PetTest`), +19 app (`pet_test.dart`). Dibujo revisado en una imagen de las 5 etapas, **no en un teléfono real**.
- (17/11) **Prueba de la unidad en la app** (la "charla con un vecino"; antes solo en la web): el paso `test` del Camino es una conversación hablada con la IA en el escenario de la unidad (`/speaking/sessions` + `/conversation`), con corrección de cada mensaje; al terminar califica toda la charla (`/path/units/{id}/test`, ≥5 respuestas, aprueba ≥6/10) y marca el paso. Con manos libres (di "stop"). `conversation_controller.dart`/`conversation_exercise.dart`, `SessionRepository.startConversation/converse/unitTest`, `ConversationStep`, `PathUnit.scenario`. **La unidad del Camino se completa entera en la app.** Sin iconos nuevos. Commit `9c973a7`, **parche 17**, **iPhone reinstalado**. +6 tests. (El servidor ya tenía todo; solo Dart.)
- (17/11) **Manos libres aguanta un error suelto del servidor** (app, errores para repasar): si la nota falla por red o 5xx dice «Sorry, something went wrong. Try again.» y vuelve a escuchar; al 2.º seguido se pausa como antes; 401/422/429 no se reintentan. `HandsFreeController.server()` (sirve para otros ejercicios). Commit `8404a17`, +2 tests (app 93 ✓). **Parche**: no lo lancé yo; otra sesión estaba compilando uno a las 00:24 y probablemente lo incluye: comprobar el número y si salió después de `8404a17`.
- (17/11) **Arreglado «database is locked» (error de servidor en errores para repasar)**: la app pide la nota y los consejos A LA VEZ; las dos peticiones subían el contador diario (`DemoGuard` → `Cache::increment`) y SQLite, con transacciones `DEFERRED`, fallaba al instante sin esperar. Ahora `transaction_mode = IMMEDIATE` (`DB_TRANSACTION_MODE` en .env lo cambia). El 500 pausaba el manos libres: la app dejaba de grabar/hablar y los AirPods salían del modo llamada (parecía que se desconectaban). Commit `21870da`, +1 test (reproduce el choque). Solo servidor: sin parche.
- (16/11) **Shadowing de la unidad en la app** (antes solo en la web): el paso `shadow` del Camino se hace ya en Flutter (tras palabras y sonido). Carga el texto de la unidad, por frase Escuchar/Lento(🐢)/Ocultar, graba y Azure puntúa (palabra por palabra + nota/fluidez/precisión), pasa con ≥75% o 3 intentos y marca el paso con el promedio (`/path/units/{id}/shadow`, exige ≥60). Con manos libres. `shadowing_controller.dart`/`shadowing_exercise.dart`, `SessionRepository.shadowing/assessShadow/unitShadowDone`, `ShadowStep`. Sin iconos nuevos (parche seguro). Commit `b8b2b59`, **parche 16**, **iPhone reinstalado**. +5 tests. La *prueba* de la unidad y el shadowing de Practicar/Hoy siguen en la web.
- (16/11) **Evaluación en vivo sin esperas largas** (servidor): las 4 llamadas de IA que un alumno espera (conversación, narración, describir foto, calificar la prueba de unidad) ahora cortan a **~25s y SIN reintentos**; los lotes de noche (definiciones, etc.) siguen con 60s + reintento. El peor caso baja de **~180s a ~25s**. Interruptor `$live` en `ClaudeService::message`. +test `ClaudeLiveTest`. Commit `368bd87`.
- (16/11) **Loaders que faltaban** (web, con `368bd87`): al terminar una conversación, loader "Calificando tu conversación…" (antes la pantalla se quedaba congelada en "Te escucho…" durante la calificación, la llamada más lenta); y aviso "Evaluando…" en shadowing. `speak.js` v14, caché del SW **v46**.
- (16/11) **Loaders que faltaban** (app Flutter, **parche 15**): en Taller/Sonido ahora sale el loader "Evaluando…" y el micro deja de verse "Grabando" mientras el servidor puntúa (`sound_controller`/`sound_exercise`); en Oído–repetir se mantiene el aviso "Preparando cómo decirlo mejor…" en el tramo de consejos (`ear_exercise`). Commit `368bd87`; parche Shorebird 15 publicado (stable, 1.0.14+16); **iPhone Air reinstalado con Xcode (16/11)**.
- (16/11) **Contenido preparado sin IA** (escrito por Claude Code, no por el API): las 2.952 palabras ya tienen definición, definición fácil y frase larga (`database/content/words/*.json`, cargado con `php artisan words:content`, que solo rellena huecos y aplica las reglas de calidad). Banco de shadowing de 216 textos (6 niveles × 12 temas × 3, `database/content/shadowing.json`) y 3 escenas AID para las 500 palabras más comunes (`database/content/aids.json`): se usan primero y la IA solo si falta. Los trabajos `words:define`/`words:simplify` quedan sin nada que hacer salvo con palabras nuevas. Copia previa: `~/Backups/w2w/database-2026-11-16-antes-contenido.sqlite`.
- (16/11) **Manos libres**: tocar el círculo de la barra mientras escucha termina al instante; en errores, silencio 1,1 s y los consejos de Azure se piden a la vez que la nota. Parche 14.
- (15/11) **Mini-taller de la palabra que fallas** (app: errores para repasar y Oído-repetir, también manos libres): tras el 1.er intento fallido, si una palabra tiene nota Azure < 60 **y** no se entendió, se practica sola (2 intentos, nota ≥ 70), luego en su trozo de frase y se vuelve a la frase. Solo la peor palabra, una vez por frase; nunca se atasca. Interruptor en Ajustes → Pronunciación. `core/utils/word_drill.dart`, `core/widgets/word_drill_view.dart`. Parche 13, iPhone reinstalado. La web no lo tiene.
- (15/11) **Errores para repasar**: tocar el micro mientras graba termina al instante (sin esperar el silencio) y la espera de silencio bajó de 1,4 s a 1,1 s (app y web). Parche 12, iPhone reinstalado, `speak.js` v13, caché v45.
- (15/11) **Errores para repasar** muestran desde el principio «Dilo así:» + la frase correcta con botón de escuchar (antes solo salía al fallar); manos libres la lee despacio. App (parche 11, iPhone reinstalado) y web (`speak.js` v12, caché v44).
- (15/11) **Métricas de aprendizaje (Capa 2) para el panel**: `metrics:snapshot` añade el bloque `learning` sin tocar uso/retención: aciertos de Oído/Vocabulario/Hablar (7 días), las 5 palabras más falladas, racha media y protectores. La demo no cuenta. +2 tests (195 ✓). Commit `6f90c08`. El panel ya lo muestra en la tarjeta de W2W.
- (15/11) **Errores para repasar**: mientras el servidor evalúa la frase, loader de W2W en el centro con «Evaluando tu pronunciación…» y luego «Preparando cómo decirlo mejor…» (mic bloqueado). En la app (parche 10, también reinstalada en el iPhone) y en la web (`speak.js` v11, caché v43).
- (15/11) **Registro solo con código de invitación** (`invitation_codes`, `InviteService`, comando `php artisan invites list|create|disable`, JSON). Varios usos, caducidad opcional, desactivar; mismo mensaje para código malo/agotado/caducado. Campo en web (enlace `/app/?invite=CODIGO`) y app (la app Android ahora tiene pantalla «Crear cuenta»). `W2W_INVITE_REQUIRED=false` lo abre. Parche 9.
- (15/11) Escalera de español según la ESCUCHA: todos empiezan como mucho en el escalón 2 (la prueba de nivel mide leer). Sube al escalón del nivel si acierta ≥80 % en Oído (≥15 respuestas/7 días) y casi no pide repetir; baja uno si <60 % o ≥15 «repeat/slower». Datos en `listening_days` (`ListeningService`); app y web avisan con `POST /api/listening/help`. Parche 8.
- (15/11) Tests: `HUERGA_AI_KEY` vacía en phpunit.xml (con la clave en .env los tests llamaban al gateway de verdad).
- (15/11) Manos libres: cuando no te entiende, dice qué oyó («I heard: …»). En «¿Qué palabra oíste?», si se parece a una opción (beach≈peach) da el consejo de pronunciación de Azure y te la dice despacio.
- (15/11) Nota por voz más tolerante: acepta casi-iguales (east→easy, goo→good) y números (one=again … four=easy); al 2.º fallo lo recuerda. Parches 6 y 7.
- (15/11) Loader de W2W mientras la app «piensa»: manos libres (círculo) y narración («Revisando lo que dijiste…»). Parche 5 de Android e iPhone reinstalado.
- (15/11) iPhone: interruptor «Micrófono de los AirPods» en Ajustes (encendido por defecto): graba por los AirPods (HFP). La app es la única que configura el audio de iOS (`record` con `manageAudioSession(false)`); antes la grabadora lo cambiaba al grabar. Android sin cambios.
- (15/11) Protector de racha: salva un día sin estudiar; 1 nuevo cada 7 días de racha (máx. 2). Migración del 15/11 aplicada (solo columnas nuevas; copia previa en `~/Backups/w2w/`).
- (15/11) FSRS (`app/Services/Fsrs.php`): cada palabra guarda stability/difficulty; las viejas arrancan desde su nivel.
- (15/11) Recordatorio automático: hora habitual (mediana del primer XP, 21 días, mín. 3) + 30 min, y dice la palabra que toca.
- (15/11) Informe semanal de fluidez: `GET /api/speaking/weekly`, tarjeta «Tu semana hablando» en web y app.
- (15/11) `metrics:snapshot` cada hora → `storage/app/metrics.json`; el panel lo muestra en la tarjeta de W2W.
- (15/11) IA por el **gateway del panel** (agente `w2w`, solo Claude; clave «Word to Word» con límite 2000/día). Probado en vivo: escenas AID y conversación de 3 turnos. (Desde el 03/12 ya no hay clave directa: solo el panel.)
- Manos libres sin bucles: número de opción, nota hard/good/easy (también en español y con errores de oído) y sí/no; tras 3 fallos pide tocar la pantalla.
- Profesión y meta del alumno: escenarios y temas según su trabajo (12 profesiones; las de developer solo para «tech»).
- (13/11) Las traducciones que hace la IA sola (`i18n:translate`) ya no tocan `lang/en.json`: van a `storage/app/i18n/` (fuera de git), así no pausan la publicación. Para fijarlas en git: `php artisan i18n:promote` y commit.
- (13/11) App Android (parche 3): pestaña Ajustes (recordatorio, trabajo, español, AirPods, salir, borrar cuenta) y W2WLoader, barras de voz en vez de la rueda de Material. Tests de pantalla con la app de verdad gracias a `test/support/test_fonts.dart`.
- (13/11) Web: «Ajustes» es ahora la 5.ª pestaña de la barra de abajo (antes estaba al final de Progreso y no se encontraba).
- (13/11) Recordatorios en el iPhone: ya estaban hechos (web push desde la app instalada en pantalla de inicio); el 13/11 a las 19:00 salió uno.
- (13/11) Voz: Azure espera como mucho 8 s y, si falla, queda «caído» 1 minuto; la web corta a los 10 s y usa la voz del teléfono.
- (13/11) «Reiniciar progreso» pide la contraseña (salvo en la demo).
- (13/11) Web: app.js partido en handsfree.js, lab.js y boot.js (boot.js va el último). Guion de prueba con Chrome automático: ver git log.
- (13/11) App: tests del inicio de sesión (entrar, contraseña mal, token guardado, 401). Laravel 13.42; composer audit limpio.
- (13/11) SQLite con modo WAL y espera de 5 s: arregla los errores «database is locked».
- Recursos de la tienda: icono 512, gráfico 1024×500 y 4 capturas en `mobile/store/`.

## Pendiente (Reynaldo)
- [ ] **Hablar con Brainy** (6-dic): dar OK para publicar (push a `main` → tests → corre la migración aditiva
  `2026_12_06_000001_add_brainy_talk_to_pets`). Después: parche Android de Shorebird (solo Dart; `--dry-run` antes) y probarlo en el teléfono.
- [ ] Mirar en el panel (IA → Agentes) qué modelo y modo tiene el agente `w2w` (Claude o local primero).
- (03/12) Escuchar las muestras de voz (Piper en_male, Kokoro mujer y hombre: carpeta `voices2` que te pasó Claude) y decidir si
  W2W pasa a Kokoro (`W2W_TTS_VOICE=en_kokoro_f` o `en_kokoro_m` en `.env`; hoy no es la de por defecto).
- [ ] **Subir la 1.0.15 (17) a Play → Prueba interna** (borde a borde, 03/12). Ya compilada con Shorebird (release 1.0.15+17,
  Flutter 3.47.9, commit `9dabf56`); el bundle está en el Escritorio del iMac: `~/Desktop/W2W-1.0.15.aab` (60 MB, firmado con la
  clave de subida). Falta: subirla, comprobar que el aviso de Play desaparece y probarla en un teléfono real con Android 15/16 y en
  uno antiguo (botones de abajo). Los parches nuevos irán con `--release-version=1.0.15+17`.
- [ ] Ver el aviso «Hoy no hay palabras nuevas» en Hoy (web clásica y Android tras abrir 2 veces, **parche 34**). Con tus ~49 repasos debería salir. No probado en teléfono real.
- [ ] Probar en el **iPhone (web en pantalla de inicio)**: Ajustes (curso, tu trabajo, Brainy), el nacimiento de Brainy, Modo Brainy y un
  botón de cuidado; un error para repasar diciendo mal una palabra (mini-taller). Activar «Avisos de Brainy» y ver que llega uno
  cuando tenga hambre (no de noche). Nada de esto se probó en un teléfono real (fluidez del dibujo en Safari incluida).
- [ ] (9-dic) **Jeremy Sparks (id 114, código «Trabajo») pasado al curso de español** a mano: `COURSE_TESTERS=1,2,114` en el
  `.env` de producción (copia: `~/backups/w2w-env.bak-20261209`) y `course_id=2`. Se había quedado en inglés porque el curso
  es-en está apagado y el código de invitación no lleva curso. Falta: que el código de invitación lleve el curso; encender
  es-en para todos cuando tenga más que 60 palabras; preguntarle a Jeremy qué ve en inglés/roto.
- [ ] **Probar el curso de español** con la cuenta `test@huergalabs.dev` (o la tuya: eres cuenta de prueba): Ajustes → «Qué aprendes» →
  Spanish for English speakers. Android: abrir 2 veces (parche 29). iPhone: instalar `W2W-iPhone.zip` de iCloud desde la MacBook.
  Apuntar lo que salga en inglés o roto. Antes: **cambiar la contraseña de esa cuenta** (tenía la de fábrica de Laravel) — quitar
  `test@huergalabs.dev` de la lista de bloqueo de Resend y usar «¿Olvidaste tu contraseña?».
- [ ] **Probar los avisos de Brainy** (Android: abrir la app 2 veces, **parche 28**; iPhone Air: instalado el 19/11 desde la
  MacBook). Encender Modo Brainy en Ajustes (pide permiso de
  notificaciones), dejar la app y esperar: debe llegar «<nombre> tiene hambre» o «<nombre> quiere jugar» a la hora en que baja a 1
  corazón. Fijarse en: si llega, si la hora tiene sentido, y si 2 avisos + el recordatorio diario son demasiados. **No probado en
  teléfono real** (solo tests). Se apagan en Ajustes → Brainy → «Avisos de Brainy».
- [ ] **Mirar la Brainy nueva en el teléfono** (Android: abrir 2 veces, parches 26 y 27; iPhone ya reinstalado). Al entrar sale el nacimiento Fijarse también en el **nacimiento nuevo**: si va fluido y si la vibración se nota bien.
  (tu cuenta aún no lo ha visto): nombre y luego color. Fijarse en: si va fluida (el cerebro tiene 680 neuronas animadas), si calienta
  o gasta batería, si en la tarjeta de Hoy se distingue, y si las neuronas encendidas corresponden a lo que llevas aprendido.
- [ ] **Ver nacer a Brainy y ponerle nombre**: al abrir la app (Android: 2 veces, parche 24; iPhone ya reinstalado) debe salir la
  animación una sola vez. Fijarse en: si la animación se ve fluida, si el teclado tapa el botón, y que mañana el recordatorio llegue
  con el nombre que le pusiste. Para volver a verla: «Reiniciar progreso» la borra (¡borra también tu progreso!); mejor pedir a Claude
  que ponga `welcomed_at` a null en tu fila de `pets`.
- [ ] Android (parche 22, abrir la app 2 veces): con audífonos Bluetooth, **Ajustes → Audífonos → Micrófono de los audífonos**.
  Encenderlo, guardar el teléfono y hacer un ejercicio de hablar. Fijarse en: si te entiende desde el principio de la frase, cuánto
  baja la calidad de la voz y si se quita la cancelación de ruido. Si va mal, dejarlo apagado (así viene) y avisar.
- [ ] iPhone: abrir Ajustes **sin** AirPods (el interruptor «Micrófono de los AirPods» debe salir apagado y en gris) y luego **con**
  AirPods (debe salir como lo dejaste y poder cambiarse).
- [ ] **Encender el experimento del Modo Brainy** cuando quieras empezar: añadir al `.env` de W2W
  `BRAINY_AB_ENABLED=true` y `BRAINY_AB_START=AAAA-MM-DD` (el día que empieza). Opcional: `BRAINY_AB_EXCLUDE_IDS=1,2` para dejar
  fuera también la cuenta de pruebas (id 2). No hace falta reiniciar. Para pararlo: `BRAINY_AB_ENABLED=false` (quien ya eligió a mano
  conserva su elección; el resto vuelve a apagado). Ojo: al encenderlo, la mitad de los alumnos que nunca tocaron el interruptor verán
  a Brainy como pantalla principal en la app Android (parche 21).
- [ ] **Revisar el informe a las 2–3 semanas de encenderlo** (no antes de 14 días): `cd ~/Code/word-to-word && php artisan
  experiments:report brainy`. Cómo leerlo: (1) mira primero el aviso de arriba; si dice «muy pocos alumnos» (menos de 20 por grupo,
  `BRAINY_AB_MIN_USERS`) las diferencias pueden ser casualidad y **no se decide nada**. (2) Las métricas que mandan son **PRÁCTICA
  REAL** (sesiones, ejercicios, palabras nuevas, repasos, Oído, minutos hablando; todo por alumno y semana) y **APRENDIZAJE** (aciertos
  y palabras bien recordadas). (3) Retención: «activos el día 7» = de los que ya cumplieron 7 días dentro, cuántos practicaron ese día.
  (4) «Uso de Brainy» es solo contexto: el grupo Brainy la ve al abrir la app, así que siempre tendrá más aperturas. (5) Si muchos del
  grupo Brainy lo apagaron a mano, es señal en contra aunque practiquen igual. **Hoy hay 6 usuarios (5 cuentan): el aviso de «muy
  pocos» va a salir seguro**; el experimento sirve de verdad cuando haya más alumnos con la app.
- [ ] **Apoyo:** poner en el `.env` de W2W `SUPPORT_ZELLE=` (tu correo o teléfono de Zelle) y `SUPPORT_PAYPAL_URL=` (p. ej.
  `https://paypal.me/tuusuario`). Sin eso `/apoyo` da 404 y el enlace no aparece en Ajustes de la web. No hace falta reiniciar.
- [ ] Probar **«Enviar sugerencia»**: en la web (Ajustes) y en la app Android (abrirla 2 veces para bajar el **parche 20**; Ajustes →
  Tu opinión). Para leer lo que llega, de momento: `sqlite3 database/database.sqlite "select created_at,type,platform,message from suggestions order by id desc"`.
- [ ] Probar a **Brainy con cuidados**: Hoy → tarjeta «Brainy» → ver las 4 barras de corazones y pulsar Comer / Jugar / Limpiar /
  Medicina (cada uno abre un ejercicio; al terminarlo, Brainy da las gracias y sube la barra). Luego **Ajustes → Brainy → Modo Brainy**:
  la pestaña Hoy pasa a ser Brainy y «Mi sesión de hoy» abre lo de siempre. Fijarse en: que los emoji de los botones se ven bien, que
  las caras se entienden (hambre, desorden, dormida de noche) y si el ritmo de las barras es bueno o agobia. Android: abrir la app 2
  veces (parche 19). Tienes ~49 repasos pendientes: Brainy nace «desordenada» y, si no bajan de 30 en un día, se pone malita (se cura
  con Medicina o limpiando).
- [ ] Probar la **prueba de la unidad en la app** (la charla con un vecino): Camino → una unidad con palabras, sonido y shadowing hechos → «Continuar la unidad» abre la conversación. Hablar ≥5 veces, pulsar «Terminar y evaluar» y ver la nota /10. Parche 17 (abrir la app 2 veces en Android) e iPhone ya reinstalado. Con esto una unidad se completa **entera** en la app. No probado en teléfono real.
- [ ] Volver a usar «errores para repasar» con manos libres y AirPods y confirmar que ya no sale el error de servidor (arreglo del 17/11, no probado en teléfono real).
- [ ] Probar el **shadowing de la unidad en la app** (Camino → una unidad con palabras y sonido ya hechos → «Continuar la unidad» abre el paso shadow): escuchar, repetir, ver las palabras en verde/rojo y que al terminar marque el paso. Parche 16 (abrir la app 2 veces en Android) e iPhone ya reinstalado. No probado en teléfono real.
- [ ] Ver los loaders de Taller/Sonido y Oído en un teléfono real (no probado aún): en Android, abrir la app 2 veces para bajar el **parche 15**; el **iPhone Air ya está reinstalado (16/11)** con ellos, solo abrir y mirar.
- [ ] Probar el mini-taller en el iPhone: decir mal una palabra en «errores para repasar» (no probado en teléfono real).
- [ ] Probar «Practicar → errores para repasar» en el iPhone y ver el loader «Evaluando…» (no probado en teléfono real).
- [ ] Crear el primer código en el panel (W2W → Invitaciones) y probar el registro en la web y en la app con el enlace `/app/?invite=…`.
- [ ] Probar en el iPhone Air con los AirPods puestos y el iPhone en el bolsillo (conversación y manos libres). No probado aún.
- [ ] Mirar la app nativa en el iPhone Air (instalada el 15/11): Progreso, Ajustes y un recordatorio.
- [ ] Abrir la app Android 2 veces para que baje el parche 4 y mirar Progreso y Ajustes (no probado en teléfono real).
- [ ] Confirmar que al iPhone le llegó el recordatorio de las 19:00 del 13/11 (el servidor lo envió sin error).
- [ ] Decidir si borrar `_to_delete/` (2 copias viejas de index.html del 31/10, fuera de git).
- [ ] Abrir la app Android 2 veces para que baje el parche 3 y mirar la pestaña Ajustes y el nuevo «cargando» (no probado en teléfono real).
- [ ] Completar la ficha de Play con el icono, el gráfico, las capturas y las descripciones (corta y completa).

## Pendiente (código)
- Hablar con Brainy: W2W no manda `user` a la pasarela (sin tope por alumno del lado del panel; el tope está en W2W). La charla de la
  app no tiene manos libres (se toca el micro en cada turno). El alumno no puede ver ni borrar lo que Brainy recuerda (solo con «reiniciar»).
- (03/12) Si se elige Kokoro: ponerlo de voz por defecto (`config/vocab.php`) y purgar la voz vieja con `tts:purge`.
- **Describir foto** (`describePicture`): la pasarela del panel solo acepta texto, así que hoy responde «La IA no respondió».
  Hace falta un camino con visión (por Brainy o el panel) o quitar el modo «picture» de las sesiones.
- [ ] **Idea de Reynaldo (19/11): W2W como núcleo con cursos** — una sola app y al registrarse se elige qué idioma aprender; el
  primero nuevo sería **español para angloparlantes** (compañeros de trabajo americanos de Reynaldo como primeros alumnos). Es
  proyecto de aprendizaje: se hace por pasos aunque no haya demanda medida. **Nada empezado.** Mapa del 19/11 (solo lectura):
  · *Base de datos*: `words` no lleva idioma (columnas `word`, `translation`, `example`, `example_es`, `definition`…) y `user_words`,
    `speaking_mistakes`, `phoneme_errors`, `unit_progress`, `level_results`, `study_days` no llevan curso; `users.cefr_level` es uno solo.
  · *Contenido*: 2.952 palabras (NGSL + `database/data/*_words.php`), `config/units.php`, `config/professions.php`, banco de shadowing.
  · *Código con el inglés dentro*: `ClaudeService` (los textos que se piden a la IA, lo más grande), `StudyController`,
    `TtsService`/`PronunciationService`/`SpeakingController` (voz y evaluación en en-US), `config/speaking.php`, taller de sonidos.
  · *Ya existe y ayuda*: la pantalla traducida al inglés (app y web), y `SpanishService`/`spanish_step` («cuánto español de apoyo»).
  · *App Flutter*: 17 archivos mencionan inglés.
  **Paso 2a hecho y APLICADO (19/11 23:33 ET, con OK de Reynaldo; copia `storage/app/backups/w2w-2026-11-20_043320.sqlite.gz`):** `2026_11_20_000001_create_courses` crea `courses`
  (nace con el curso 1 `en-es`), añade `words.course_id` y `users.course_id` (por defecto 1) y cambia la palabra única por
  (curso, palabra). Solo añade; se puede deshacer (hay test). Ensayada sobre una copia de la base real: 2.952 palabras y 7 alumnos al
  curso 1, 83 progresos intactos, 6 ms; en la real salió igual. Modelo `Course`, `CourseTest` (5). Para deshacer: `php artisan
  migrate:rollback --step=1`. **Siguiente, paso 2b:** que las consultas de palabras filtren por el curso del alumno (~26 archivos).
  **Paso 2b hecho (19/11):** `App\Support\CurrentCourse` (el curso del alumno de la petición; sin alumno, el 1; `run($id, fn)` para
  que un comando trabaje con otro) + **regla global en `Word`**: toda búsqueda de palabras ve solo el curso actual y una palabra nueva
  nace en él (`Word::withoutGlobalScope('course')` para mirar todos). Cubre también las rutas `/words/{word}/…` (otra de otro curso =
  404). `CourseScopeTest` (5): un alumno de inglés no ve palabras de otro curso en 11 pantallas ni por id. **Sin cubrir a propósito
  (para el paso 5):** el progreso (`user_words`, errores, niveles, unidades) aún no va por curso, y los `join('words')` a mano
  (`StudyController::families`, `MetricsSnapshot`) no pasan por la regla; las tareas que recorren alumnos (recordatorios) usan el
  curso 1 y habrá que envolverlas en `CurrentCourse::run` cuando haya alumnos en otro curso.
  **Paso 3a hecho (19/11):** la evaluación de pronunciación y la transcripción (Azure y Whisper) usan `courses.speech_locale` del
  curso del alumno (`CurrentCourse::speechLocale()`) en vez de «en-US» fijo. Para el curso 1 no cambia nada. **3b hecho:** `TtsService` lee más despacio el idioma que se
  aprende en el curso (antes: «inglés» fijo). **3c hecho:** `App\Support\CoursePack::get('speaking.scenarios')` lee el CONTENIDO
  (conversaciones, temas, tipos de error, banco de shadowing, unidades, profesiones) del paquete del curso en `config/courses.php`
  (solo lo que cambia; lo demás se hereda de los archivos de siempre); 29 lecturas pasadas y un test que vigila que nadie lo pida con
  `config()` a secas. Las REGLAS del motor (metas, tiempos, umbrales) siguen en `config()`. **Falta del paso 3:** (3d) los textos que
  se piden a la IA en `ClaudeService` (~47 menciones de inglés/español; mejor hacerlo junto con el curso mínimo de español, para
  probar con respuestas de verdad); (3e) el taller de sonidos (lista de sonidos del inglés); (3f) el parámetro `lang=en|es` de la API
  debería ser `learn|from` (toca la app: parche); (3g) `config/spanish.php` y `SpanishService` = «idioma de apoyo», hoy con nombre de español.
  **Paso 4 empezado (20/11): curso `es-en` «Spanish for English speakers», APAGADO, con 60 palabras.** Decidido por Reynaldo: se
  diseña **igual que el de inglés** (palabras por frecuencia y nivel —A1 = 500—, 9 datos por palabra, familias, unidades,
  conversaciones). Ficha en `config/courses.php` (`es-en.course`); contenido en `database/content/courses/es-en/words/part*.json`
  (escrito a mano, sin IA); se carga con `php artisan courses:load es-en [--dry-run]` (repetible: actualiza, no duplica; solo cursos
  de la lista fija; `LoadCourseTest` vigila que cada ficha esté completa). En la base real: curso 2, 60 palabras (20 nombres y 40
  verbos muy comunes), 0 alumnos; un alumno de inglés no las ve. En esta tabla, para el curso de español, `translation` y
  `example_es` van en INGLÉS (el nombre de la columna `example_es` es herencia: significa «ejemplo en el idioma del alumno»).
  **Shadowing propio (20/11):** `database/content/courses/es-en/shadowing.json` (A1: 12 textos, uno por tema, 60 frases en español,
  escritos a mano). La clase del curso de español solo usa shadowing (`speaking.session_modes` en su paquete): narración, imagen y
  conversación siguen con instrucciones de IA para inglés. `ShadowingBank::sentencePattern()` y las dos validaciones de
  pronunciación aceptan acentos, ñ, ¿ y ¡ fuera del curso de inglés. Reynaldo lo vio en el iPhone: tras 3 palabras en español, la
  clase le pedía repetir frases en inglés.
  **Pasos de la clase por curso (20/11, parche 31; iPhone `W2W-iPhone-0148.zip` en iCloud):** `/session/today` manda `plan.steps`
  (del paquete: `session.steps`; null = todos). La app (`SessionPlan.fromToday`, `TodayData.has`) se salta «sound» y «narrate» si el
  curso no los tiene y habla con `ShadowStep`. Motivo: Reynaldo vio en el iPhone «Pronunciation: the sound /θ/ — think» en la clase
  de español: el taller de sonidos (`soundWords`) y la narración viven en la app y son del inglés. La pantalla Practicar aún ofrece
  los sonidos del inglés en cualquier curso.
  **Textos del servidor en el idioma del alumno (20/11):** `App\Support\Ui::t('…:n…', [...])` traduce con `lang/en.json` cuando el
  idioma propio del curso no es el español (en el curso de inglés no cambia nada). Pasados por él: nombre del nivel y «lo que
  puedes hacer», logros, tareas de «qué hacer hoy» (con huecos `:n`) y etiquetas de tipos de error. +44 traducciones escritas a
  mano; un test exige traducción para todos. La narración ya no se propone en «qué hacer hoy» si el curso no la tiene. Motivo:
  Reynaldo vio textos en español en Progreso con la pantalla en inglés. **Quedan en español** (vienen del paquete del curso de
  inglés): conversaciones, profesiones, familias y unidades; y los correos (verificación, contraseña).
  **Falta del paso 4:** las otras ~440 palabras de A1 (días, números, palabras gramaticales, familias), unidades y conversaciones del
  curso, y probarlo de verdad con una cuenta de prueba en el curso 2 (hoy solo se puede poner a mano: `users.course_id`).
  **Paso 5 empezado (20/11): elegir curso en Ajustes.** Servidor: `GET /api/courses` y `PUT /api/course {code}` (`CourseController`):
  solo cursos activos; los apagados solo los ven las cuentas de `vocab.course_testers` (`COURSE_TESTERS`, por defecto ids 1 y 2);
  `/me` trae `course`. **Progreso por curso**: regla global en `UserWord` (apoyada en la de `Word`): cambiar de curso no borra ni
  mezcla; «Reiniciar progreso» sí borra el de todos. App: `settings/presentation/course_card.dart` (Ajustes → «Qué aprendes», arriba;
  solo sale con ≥ 2 cursos), **parche 29**; iPhone: zip en iCloud Drive (`W2W-iPhone.zip`) para instalar desde la MacBook.
  `CourseChoiceTest` (5), +2 en `CourseScopeTest`, `course_card_test.dart` (5). **Parche 30 (20/11):** la app ya hace caso a `spanish.ui` del
  servidor (antes decidía el idioma de la pantalla solo por el escalón: en el curso de español seguía todo en español) y refresca el
  perfil al cambiar de curso. iPhone: `W2W-iPhone-0135.zip` en iCloud Drive. **Paso 5 hecho (20/11):** elegir curso al REGISTRARSE
  en app y web (84607db servidor, 96b3cd0 app/web; **parche 33**). Falta: el nivel (`users.cefr_level`), los errores al hablar, los sonidos, las unidades y los exámenes aún son uno solo
  por alumno, no por curso; la racha, los puntos y Brainy son comunes a todos los cursos (a propósito, por ahora).
  Pasos propuestos: (1) mapa ✅ · (2) tabla de cursos + curso en palabras y progreso (migración: OK de Reynaldo y copia) · (3) sacar
  el inglés a configuración · (4) curso de español mínimo (50–100 palabras + conversación, mejor con frases de su trabajo) · (5) elegir
  curso al registrarse · (6) verbos y sonidos del español. Los pasos 2–3 no cambian nada a la vista.
- [ ] Avisos de Brainy · siguientes: no avisa de desorden ni de «malita» (dependen de los repasos, no solo del reloj); el aviso
  no abre directamente el cuidado (abre la app); la web (iPhone sin app nativa) no tiene Brainy ni estos avisos. Las horas de noche
  del servidor usan `vocab.timezone` (Nueva York) y no la zona del alumno; la app sí aplica la hora local (nada entre 21:00 y 08:00).
  Ojo con el experimento A/B: los avisos pasan a ser parte de lo que recibe el grupo Brainy.
- [ ] Brainy nueva: medir en teléfono real y, si va justa, bajar neuronas (`BrainCloud._(680)`) o señales. Diseño de Figma de
  referencia: https://www.figma.com/design/e7DC7WFNKeuX5obmXOZ1ze (hoja «Brainy · personaje nuevo»).
- [ ] Brainy en el flujo (siguiente de la idea de Reynaldo): que reaccione al terminar la sesión (resumen con ella) y, con cuidado de
  no frenar el ritmo, tras cada ejercicio. Y que «Empezar» de la bienvenida abra directamente el primer ejercicio.
- [ ] **Metodología (revisión del 19/11):** el diseño es correcto (FSRS-4.5 bien implementado, recordar activo, Oído, shadowing, errores
  propios espaciados) pero **no hay datos para decir que funciona**: solo un alumno activo (Reynaldo, 8 días; 85 % de aciertos en
  repasos). Falta: (a) ~~decir por qué hoy no hay palabras nuevas~~ hecho el 21/11; (b) **hablar apenas se usa** (1 minuto en 9 días con meta de 5 al día; 2 sesiones guiadas completas): replantear la
  sesión para que hablar sea el centro y medir minutos reales — pensarlo con Reynaldo; (c) más alumnos antes de juzgar el método.
- [ ] Experimento Brainy: el panel recibe `experiments.brainy` en `metrics.json` pero aún no lo pinta. Límites conocidos del informe:
  los repasos y ejercicios salen de los puntos del día (`xp_days.by_source`), que tienen tope diario (100 repasos buenos); «palabras bien
  recordadas» cuenta todas las del alumno, no solo las de después de entrar; solo cuentan alumnos cuya app informó (la web no tiene Brainy).
- [ ] Sugerencias: **verlas y cambiar su estado** (new → reviewing → done / dismissed). Hoy solo se guardan; el panel recibe el conteo
  en `metrics.json` (bloque `suggestions`) pero aún no lo pinta ni hay pantalla para leerlas. Sin capturas de pantalla (decidido).
- [ ] Brainy · ajustar con datos reales: los puntos, metas y ritmos de `config/pet.php` están puestos a ojo (horas por corazón, cuánto
  da cada cosa, topes de desorden). Sin hacer del diseño del HANDOFF: **avisos locales** de Brainy (máx. 2 al día, nunca de noche; no
  añadí ninguno), frases con solo palabras ya aprendidas (hoy son 6 frases fijas de inglés muy fácil), árbol de evolución con dibujo
  (hoy es una lista con fechas). Sigue el **Paso 6b** («Enséñale una palabra»).
- [ ] (opcional) Usar `hf.server()` en los demás ejercicios de manos libres (Oído, Sonido, shadowing, narración) para que un error suelto tampoco los pause.
- Palabras nuevas que se añadan: escribir su contenido con Claude Code y `words:content` (si no, las rellena el API de noche como antes).
- [ ] La pestaña Hoy de la app no muestra el protector (`/session/today` no lo trae); solo Progreso.
- [ ] (opcional) Seguir partiendo `public/app/app.js` (~1100 líneas): niveles, conversación.
- [ ] (opcional) Cloudflare mete su script de estadísticas (beacon) y la CSP lo bloquea: apagar «Web Analytics» automático en Cloudflare para W2W o dejarlo así (no rompe nada).
- [ ] **Idea a futuro: W2W en el carro (CarPlay / Android Auto).** Decidido (19/11): ahora NO; es código nativo en los dos sistemas (versión nueva, no parche), solo admiten ciertas categorías (W2W entraría como «audio»; «educación» no existe), la pantalla es de ellos (sin Brainy ni ejercicios) y el micrófono para evaluar el habla es dudoso. Con ~5 alumnos no compensa. Pasos, en orden: (1) Reynaldo prueba el **modo manos libres por Bluetooth en un carro real** (¿sale por las bocinas?, ¿el micrófono del carro entiende?) — sin código; usar la página `/prueba-micro` (una prueba con el teléfono solo y otra con el carro, y pasarle a Claude lo de «Copiar resultados»); (2) controles en pantalla de bloqueo y volante (pausa/siguiente): cambio nativo pequeño y base de lo siguiente; (3) CarPlay y Android Auto de verdad cuando haya más alumnos y alguno lo pida. En el carro, solo escuchar y repetir (nada que obligue a mirar o tocar). **Por verificar antes de decidir:** si Apple abrió CarPlay a apps de conversación por voz (encajaría mejor que «audio»).

## Decisiones
- (03/12) Voz inglesa de W2W: `en_male` (Piper john) en vez de `en_female`; Kokoro instalado en brainy-tts pero aún no por defecto.
- (20/11) Web = app: Brainy completo también en la web. Los avisos de Brainy en la web los manda el servidor (la web no puede programar
  avisos locales); se guardan en `pets` (migración aditiva aprobada por Reynaldo).
- (19/11) **Actualizar el iPhone fuera de casa**: la app compilada en el iMac ya va firmada para el iPhone, así que se instala desde
  cualquier Mac con Xcode: `ditto -c -k --keepParent build/ios/iphoneos/Runner.app W2W-iPhone.zip` → iCloud Drive → en la MacBook,
  iPhone por cable y `xcrun devicectl device install app --device <UDID> <ruta a Runner.app>` (arrastrar el archivo a Terminal para
  la ruta). Probado el 19/11. TestFlight + Shorebird sigue siendo la opción para que llegue solo.
- (19/11) **Brainy SÍ manda avisos, solo en Modo Brainy** (cambia lo del 18/11 «no manda avisos»): locales (sin Firebase, por
  parche), cuando va a tener hambre o va a querer jugar; máx. 2 programados, separados ≥ 3 h, nunca entre 21:00 y 08:00, nunca con
  culpa (hay test de palabras prohibidas). Interruptor propio, encendido por defecto. Push de servidor (Firebase) descartado por ahora:
  es cambio nativo y versión nueva en Play.
- (19/11) **CarPlay / Android Auto: ahora no.** Primero probar manos libres por Bluetooth en un carro; ver «Pendiente (código)».
- (19/11) Brainy es el personaje con cúpula y cerebro de neuronas dentro (no un cerebro con patas, ni cabeza-cerebro, ni 3D que gira).
  Nace neutra y con las neuronas blancas; el color lo elige cada alumno y las neuronas se encienden al aprender. Rive quedó
  descartado por ahora (su MCP pide plan de pago y el motor obliga a versión nueva en Play).
- (19/11) Animaciones de Brainy: por ahora con código (sin archivos nuevos → parche). Para más calidad: **Lottie** (After Effects o
  LottieFiles → JSON; el paquete `lottie` de Flutter parece ser solo Dart, **por comprobar**) o **Rive** (el mejor para mascotas
  interactivas, pero su motor es nativo → versión nueva en Play). Un archivo de animación nuevo es un asset: no cabe en un parche
  salvo que se baje del servidor.
- (19/11) Cada alumno nombra a su mascota; «Brainy» sigue siendo la marca y el nombre por defecto. El nacimiento y los avisos con su
  voz son **para todos** (aunque eso acerque los dos grupos del experimento A/B: con tan pocos alumnos no iba a concluir pronto).
  El nombre solo lo ve su dueño (si algún día sale en la liga, habrá que filtrar palabras).
- (19/11) Primero ponerse al día, luego palabras nuevas (freno a los 20 repasos atrasados). Lo que se olvida se reaprende el mismo día.
- (19/11) Si Brainy gana protagonismo se decide con datos: experimento A/B con «práctica real» y «aprendizaje» como métricas
  principales, no los clics en Brainy. El alumno siempre puede cambiar el modo y su elección se respeta.
- (19/11) Apoyo voluntario: se llama «apoyo», nunca «donación»; Zelle (EE. UU.) y PayPal (resto del mundo); **solo en la web**. En la
  app Android no se enlaza ni se mencionan pagos (política de Google Play); como mucho, el texto neutro «huergalabs.dev».
- (19/11) Sugerencias sin capturas de pantalla por ahora.
- (18/11) Brainy (mascota): diseño propio dibujado con código; todo se calcula en el servidor. Con los cuidados (6a+) ya tiene estados
  (hambre, desorden, malita, dormida), pero **nunca muere, no culpa ni dramatiza** y no manda avisos. Cuidarla = estudiar: los botones
  no dan nada, lo da el ejercicio. La etapa nunca baja. Modo Brainy apagado por defecto y sin quitar nada de la app normal.
- (15/11) No usar Claude Code como IA en vivo para los alumnos (términos de uso, lentitud, seguridad). Sí para preparar contenido de antemano.
- (16/11) Shadowing portado a la app **solo para la unidad del Camino** (lo que pidió Reynaldo). El shadowing de Practicar/Hoy sigue en la web por ahora.
- (17/11) Prueba de la unidad (conversación) portada a la app: la unidad del Camino se completa entera en Flutter. La *Conversación* libre de Practicar y el *Describe la imagen* siguen en la web.
- (16/11) Reafirmado: un **agente/suscripción de Claude como backend de los alumnos = no** (términos de uso + lentitud). Si el objetivo es **cero coste de API**, el sustituto real es un **modelo local en el Mac** (como Whisper/TTS) para la evaluación dinámica, + seguir ampliando el contenido precocinado. **Pendiente**: prueba de un modelo local comparando calidad/tiempo contra Claude antes de decidir. Mientras, el API ya está acotado (2000/día) y en vivo corta a ~25s.
- (15/11) Mini-taller de palabra: al terminar la frase, nunca a mitad; en conversación/narración, no se interrumpe.
- (15/11) Registro por invitación: códigos de varios usos con límite, creados por Reynaldo desde el panel.
- (15/11) La escalera de español tiene en cuenta cómo entiende el alumno al oír, no solo la prueba de nivel.
- (15/11) Prioridad: que la gente vuelva y medirlo antes que añadir funciones. MySQL cuando haya ~100 usuarios activos.
- (15/11) FSRS activado para todos, con interruptor para volver al clásico. Gateway de IA sí (cuando exista la clave).
- (15/11) iPhone: app nativa instalada con Xcode (además de la web).
- Parches de Shorebird: solo iconos de Material que ya estaban en la versión de Play (la fuente de iconos va recortada). Un icono nuevo = versión nueva en Play, o elegir uno que ya se use.
- Estilo Duolingo: sesión diaria guiada, camino por unidades, XP; enfoque en hablar con fluidez.
- Abierto a otros usuarios, no solo para Reynaldo.
- Nombre visible: W2W.
