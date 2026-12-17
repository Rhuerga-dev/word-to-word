# Plan W2W · Módulos, repaso hablado, ritmo adaptativo y entrenador

_16-dic-2026 · borrador para revisar. Nada de esto está hecho todavía._

## ⚠️ Antes de nada: «Enséñale una palabra» ya está en producción
- Comprobado: los commits de la rama `pet-6b` (`4d74a84`, `7e1f5a4`) ya están en `~/apps/word-to-word` (publicación `a2f43b1`).
  El PENDIENTES decía «sin fusionar»: ya no es verdad.
- En la **web** ya sale el botón «Enséñale una palabra» en Modo Brainy. En la **app** no (el parche no salió).
- La migración `add_teach_to_pets` probablemente ya corrió con la publicación automática (no lo pude confirmar desde aquí).
- Como decidiste que no se usa con Brainy, la **Fase 0** lo apaga.

## Resumen
1. El vocabulario se divide en **módulos de 100 palabras** (de la más usada a la menos). Solo ves el actual; se pasa con una prueba hablada (≥80 %) y se abre el siguiente.
2. **Repaso hablado** en lugar de los botones «otra vez / difícil / bien». Al principio se califica **solo la palabra** (si la dijiste, si el sentido es correcto, cómo la pronunciaste). Se reutiliza el corrector de 6b, sin Brainy.
3. **Ritmo adaptativo** semanal: empieza en 20 palabras nuevas al día, entre 5 y 40, con aviso y un interruptor en Ajustes.
4. **Entrenador semanal** (*coach*): mira tus fallos, te da un consejo y 5 ejercicios. Casi todo con reglas gratis; la IA solo redacta el consejo, con tope de gasto.
5. Orden: primero cambios solo en el servidor; luego **versión nueva en tiendas** con Riverpod 3; después **parches** de Shorebird.

## Qué se queda, qué cambia, qué se quita
**Se queda:** FSRS, `user_words`, XP, racha, Oído, taller de sonidos, errores para repasar, verbos, cursos, el freno de palabras nuevas cuando hay muchos repasos atrasados, y Brainy como mascota (se alimenta de tu progreso).

**Cambia:**
- Las palabras nuevas salen **solo del módulo actual**.
- `daily_new`: de 10 por defecto a 20, y se ajusta solo.
- La pantalla Hoy añade el módulo, el aviso de ritmo y el entrenador.
- El repaso pasa a ser hablado. **Sin internet sigue el repaso con el dedo**, que se guarda y se envía después.
- Brainy también crece con los módulos aprobados.

**Se quita:** «Enséñale una palabra» (botón, pantalla y rutas). La columna `pets.taught` se queda sin uso (borrarla no aporta nada).

**Módulos y Camino — recomiendo que convivan con papeles distintos:**
- La pestaña **Camino pasa a «Módulos»**: es el camino principal.
- Las 30 unidades actuales (sonido, shadowing y la charla con nota) pasan a **Practicar → «Situaciones»**, y se abren según el módulo (A1 al pasar el módulo 1, A2 al pasar el 5…).
- Por qué no mezclarlas: las unidades eligen palabras por **tema**, los módulos por **frecuencia** (tu regla de «mucho vocabulario primero»). Y las charlas son justo la práctica de frases para más adelante.
- Por qué no borrarlas: el progreso, los logros y los puntos de Brainy ya dependen de ellas. Nadie pierde nada.

## Base de datos
Todas las migraciones **solo añaden** (no borran nada). Se corren solas al publicar: **cada una necesita tu OK** y una copia de la base antes.

| Migración | Qué añade |
|---|---|
| `add_module_to_words` | El número de módulo de cada palabra general, de 100 en 100 por frecuencia. A1 = módulos 1–5, A2 = 6–10, B1 = 11–20. Estable: una palabra nueva va al último módulo. |
| `create_module_progress` | Por alumno y módulo: estado (actual / aprobado / saltado), cómo se aprobó, mejor nota, intentos, palabras falladas. |
| `create_review_logs` | Una fila por repaso: nota, método (dedo / voz / prueba), resultado, nota de la palabra. **Hoy no hay historial de repasos**, y sin él no se puede medir el % de aciertos semanal. |
| `add_pace_to_users` | `daily_new_auto` (sí/no) y `grading_mode` (`word`; `sentence` = modo exigente, para el futuro). |
| `create_pace_changes` | Cada cambio de ritmo semanal y su motivo. |
| `create_coach_reports` | El informe semanal del entrenador. |
| `create_daily_counters` | Topes diarios de IA del repaso hablado y del entrenador. |

**Cómo pasan los alumnos que ya hay (sin perder nada):** no se toca nada de lo existente. La primera vez que el alumno abre Módulos:
1. Módulos **por debajo de su nivel** y casi sin estudiar → «saltado por tu nivel» (puede hacer la prueba si quiere).
2. Módulos con **80 % o más** de las palabras ya aprendidas → aprobados sin prueba; las que falten salen primero.
3. El primer módulo con menos del 80 % → **módulo actual**.
4. Si no queda ninguno para ser el actual (nivel por encima de todos los módulos, p. ej. C1), el módulo más alto
   que no esté aprobado pasa a ser el **actual** (no «saltado»). Si están todos aprobados, no hay módulo actual.
- `daily_new` = 10 (el valor por defecto) → pasa a 20 con ajuste automático. Otro número (lo eligió el alumno) → se respeta, sin ajuste automático.
- Comando `php artisan modules:carry-over --dry-run` para ver, alumno por alumno, cómo quedaría **sin guardar nada**.
- _Ajustes al hacer la F1 (16-dic):_ (a) un módulo por debajo de tu nivel con menos del 80 % queda «saltado» aunque lo hayas
  estudiado a medias (si no, alguien de A2 volvería al módulo 3 por haber visto 40 palabras; FSRS sigue repasándolas);
  (b) una palabra nueva llena el último módulo hasta 100 y luego abre uno nuevo (nunca se renumera); (c) el comando por
  defecto **no guarda nada**; para guardar hace falta `--apply`.

## Servidor (API)
- `GET /api/modules` — módulo actual, progreso, si ya puede hacer la prueba, y la lista de Repaso.
- `GET /api/modules/{n}/pack` — el contenido para guardar en el teléfono (palabras, traducción, definición fácil, frase corta y su traducción, tu progreso por palabra y una `version` para saber cuándo volver a bajarlo). Los audios no van dentro: el teléfono los pide a `GET /api/tts` y los guarda. Solo el actual, el siguiente si vas por el 80 %, o los ya pasados/saltados (repaso).
- `POST /api/modules/{n}/test` y `/test/answer` — la prueba hablada, calificando solo la palabra.
- `POST /api/words/{word}/speak-review` — el repaso hablado: voz → texto → ¿está la palabra (o una forma suya)? → ¿sentido correcto? (IA con tope; si no, palabras clave) → nota de pronunciación de esa palabra → nota FSRS (mal = `again`, a medias = `hard`, bien pero mala pronunciación = `hard` + consejo, bien = `good`). La gramática del resto solo da un consejo opcional. Hecho (F4, servidor): `{mode: say|explain, heard | audio, word_score?}`; el audio solo pasa por Whisper local y la nota de pronunciación la manda la app (`word_score`, p. ej. de `/words/{word}/pronunciation`); el servidor no llama a Azure aquí. Topes en `config/modules.php` → `speak_review`.
- `PUT /api/settings` — palabras al día (5–40) y ajuste automático.
- `GET /api/coach` — el informe de la semana.
- Interruptor `W2W_MODULES=off|testers|on`: **primero solo para ti**.

## App (Flutter) con la arquitectura fijada
- **Paso de Riverpod 3 antes de todo lo nuevo**: Riverpod 2.6 → 3, Flutter 3.50, go_router 18; los 2 `StateProvider` pasan a `Notifier`; los `Navigator.push` de Verbos pasan a go_router. **Ojo:** Riverpod 3 reintenta solo lo que falla; hay que configurarlo para que **no reintente sin red ni con 401**. Es una **versión nueva en tiendas** (cambia una librería), no un parche.
- Funciones nuevas con **tres capas** (`data/`, `domain/`, `presentation/`) y sus pruebas: `modules/` (incluye guardar el módulo en el teléfono y bajar el siguiente al 80 %), `review/` (repaso hablado; sin red → con el dedo), `pace/` (ritmo), `coach/` (entrenador).
- Funciones que se tocan y pasan a tres capas: `today/` y `path/` (que queda como «Situaciones»).
- `session/` (unos 20 archivos) **no** se migra entera ahora: solo cambia cómo arma el plan.
- `pet/`: solo se quita «Enséñale una palabra».

## Fases (cada una se publica sola)
_Servidor = publicación automática. Parche = Shorebird, solo Dart. Tienda = versión nueva en Play e iOS. Tamaño: S / M / L._

| Fase | Qué | Cómo sale | Tamaño | Riesgo |
|---|---|---|---|---|
| **F0** | Apagar «Enséñale una palabra» en la web y el servidor; corregir el PENDIENTES | Servidor | S | Bajo |
| **F1** | Datos de módulos + historial de repasos (interruptor apagado) | Servidor | M | Medio (migraciones) |
| **F2** | Versión 1.0.16: Flutter 3.50 + Riverpod 3 + paquetes (sustituye a la 1.0.15 que nunca subió) | **Tienda** | M | Medio-alto |
| **F3** | Pantalla Módulos + descarga para usar sin internet | Servidor + Parche | L | Medio |
| **F4** | Repaso hablado (solo la palabra) | Servidor + Parche | L | Alto (calidad de la nota y costo) |
| **F5** | Prueba del módulo y desbloqueo | Servidor + Parche | M | Medio |
| **F6** | Ritmo adaptativo semanal | Servidor + Parche | M | Bajo |
| **F7** | Entrenador semanal | Servidor + Parche | M | Bajo |
| **F8** | Limpieza (borrar el código de 6b, actualizar la web) | Servidor + Parche | S | Bajo |

Cada fase lleva sus pruebas (servidor y app con repositorios falsos).

## Decisiones (16-dic: Reynaldo aceptó todas las recomendaciones)
1. **¿Riverpod 3 primero, como versión en tiendas (F2)?** → **Sí.** Si no, todo lo nuevo se haría con Riverpod 2 y habría que rehacerlo. Choca con lo que decidiste («después de la herramienta de Amazon»). Propuesta: F0 ya (urgente y solo servidor), F1 cuando quieras, F2 en adelante cuando termines Amazon.
2. **Unidades del Camino: ¿«Situaciones» en Practicar o borrarlas?** → **Situaciones.** No se pierde nada.
3. **Tamaño de la prueba del módulo.** → **30 palabras** (las que fallaste + otras al azar, unos 5 minutos). Las 100 cansan.
4. **¿Las palabras de Freelance, Familia y personales entran en los módulos?** → **No.** Siguen en FSRS como «extra» después de las 20 del día.
5. **¿Migrar `session/` entera a tres capas ahora?** → **No**, en una fase aparte.
6. **Principiantes: decir la traducción en español, ¿cuenta como «bien»?** → **Sí** en el primer escalón; «a medias» después.
7. **¿Cómo pide la palabra el repaso hablado?** → Alternar: «Di la palabra en inglés» (ves el español; barato, sin IA) y «Explícala o úsala en una frase» (ves la palabra; IA con tope).
8. **Alumnos de hoy: `daily_new` 10 → 20 automático; otro número se respeta.** ¿De acuerdo?
9. **¿La web tiene módulos?** → Solo la tarjeta del módulo; la prueba y el repaso hablado, más adelante.
10. **Encendido:** primero **solo tú** 1–2 semanas, luego todos.
11. **(16-dic, idea de Reynaldo) «Mira y dilo»**: tercer tipo de pregunta del repaso hablado, solo para palabras que se pueden dibujar. Se empieza con el **emoji** que ya tiene la palabra (gratis, sin peso, sin internet); fotos de verdad más adelante si funciona. Se aceptan sinónimos cercanos (*dog* / *puppy*) con la misma corrección. Va con la F4 o justo después.
    - **Hecho (servidor, 16-dic):** `mode=look` en `POST /api/words/{word}/speak-review` (sin IA, como «say»; sinónimos → «bien» y nombra la palabra; español → mal con consejo), solo para las 253 palabras de la lista curada `database/data/look_words.php` (curso 1, con emoji); el paquete del módulo trae `picture` (emoji o null) y la lista entra en su `version`.

## Riesgos y lo que no se puede probar aquí
- **Cuota gratis de Azure** (5 h de audio al mes): con 20 palabras al día y repaso hablado, con pocos alumnos se acaba. Después entra Whisper + Brainy local, que puede **dar notas de más**. Vigilar el uso.
- **La nota del sentido** con la IA y el Whisper reales nunca se probó (6b solo con respuestas falsas). Antes de encenderlo para todos: probar unas 30 respuestas tuyas.
- **Aprobar de más** a alumnos viejos que «aprendieron» palabras que ya olvidaron: FSRS las sigue repasando.
- **Que la prueba bloquee**: se puede repetir el mismo día y las falladas se repasan primero.
- **Riverpod 3** puede cambiar cómo se comporta sin red y con manos libres: solo se ve en un teléfono.
- **Hay que probar en el iPhone y el Android (desde el iMac):** descarga del módulo en modo avión, espacio usado, grabar con AirPods, que llegue el aviso de ritmo, instalar la 1.0.16 encima de la 1.0.14 de Play, y los parches de iOS sobre la versión nueva.
- **Migraciones:** solo añaden, pero se corren solas al publicar → OK y copia de la base antes de cada una.
