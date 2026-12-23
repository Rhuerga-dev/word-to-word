# Plan W2W · Un solo camino de 0 a 100 y una app más simple

_23-dic-2026 · decidido con Reynaldo («hay mucha información regada», «un camino lógico y educativo desde 0 a 100»). Prototipo:
página «W2W, camino y pantallas». Se enciende primero solo para él; los alumnos siguen con la app de siempre hasta que la apruebe._

## Las etapas
| Hasta | Nivel | Qué aprende | Ejemplo |
|---|---|---|---|
| 10 | A1 | Sonidos y primeras palabras | coffee, dog, house |
| 20 | A1 | Decir qué es y cómo está | This is my car. I am tired. |
| 30 | A1 | Contar qué está pasando | The dog is running. |
| 40 | A1 | Tu día a día | I work in Miami. |
| 50 | A2 | Hacer preguntas | Where do you live? |
| 60 | A2 | Contar lo que pasó | I went to the store. |
| 70 | A2 | Hablar de planes | I am going to call you. |
| 80 | B1 | Explicar y opinar | I think so because… |
| 90 | B1 | Resolver cosas de verdad | médico, trabajo, llamadas |
| 100 | B1 | Conversar sin guion | 10 minutos seguidos |

- **Pasar de etapa**: ≥ 8 de 10, reacción < 2 s y usarlo en una charla corta con Brainy.
- **La IA propone y el alumno decide**: repetir una parte, reforzar un sonido, cambiar el ritmo, temas de su vida. Siempre dice por qué.
  Primero reglas gratis con sus datos (fallos, `reaction_ms`, qué falta en las frases); la IA solo redacta, con tope diario.
  Nunca salta una etapa sin la prueba.

## La app
- 3 pestañas: **Hoy** (un botón y una línea), **Practicar** (Hablar · Palabras · Oído), **Yo** (camino, sugerencia, ajustes).
- «Empezar» siempre igual: imágenes (2 min) → frases (3) → úsalo con Brainy (4) → lo que fallaste ayer (1).
- Reglas: una acción principal por pantalla; los números al final; si algo entra en Hoy, algo sale. No se borra nada.

## Orden de trabajo
1. **Etapa 3, frases con dibujos** (en marcha): `/api/sentences`, pantalla «¿Qué está pasando?».
2. Sesión «Empezar» con los 4 pasos, usando lo que ya existe.
3. Las 3 pestañas, detrás de un interruptor.
4. Etapas 1, 2 y 4 y la prueba de cada etapa.
5. Sugerencias para cada alumno.
6. Etapas 5–10.
