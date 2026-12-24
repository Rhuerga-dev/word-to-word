# Contract: the journey (0-100 path, «Empezar» and 3 tabs)

Server and app are built in parallel against this. Plan: `plan-camino.md`. Everything is behind `ModuleService::enabledFor()` and the
English course, like `/api/look`: 404 = the app shows the 5 old tabs exactly as today.

## GET /api/journey
```json
{
  "stage": {"number": 3, "from": 20, "to": 30, "level": "A1", "title": "Contar qué está pasando", "example": "The dog is running.",
            "percent": 24, "practice": "sentences", "test": {"unlocked": true, "needs": ["Habla un rato con Brainy"]}},
  "stages": [{"number": 1, "to": 10, "level": "A1", "title": "…", "example": "…", "state": "done|current|locked", "ready": true}],
  "today": {"done": false, "steps": [
    {"id": "images", "title": "Imágenes", "minutes": 2, "done": true},
    {"id": "sentences", "title": "Frases", "minutes": 3, "done": false},
    {"id": "talk", "title": "Úsalo con Brainy", "minutes": 4, "done": false, "topic": "…", "goal_turns": 4, "turns": 1},
    {"id": "mistakes", "title": "Lo que fallaste", "minutes": 1, "done": false, "count": 3}]},
  "suggestion": {"id": "missing-is", "text": "Repite las frases con «is».", "why": "Ayer te faltó en 4 de 10.", "action": "sentences", "accepted": false}
}
```
- `percent` = 0-100 of the whole path (between `from` and `to`). `ready: false` = that stage has no content yet («Próximamente»).
- `stage.practice`: `images` (words) or `sentences`; what the stage test and the main step use.
- Steps are always these four, in this order. A step with nothing to do (no mistakes) comes with `done: true, "empty": true`. `done` is worked
  out by the server from what was practised today (server's learner day), so closing the app loses nothing.
- `suggestion` null when there is nothing worth saying. Rules only, no AI call. One at a time.
- Titles and texts are Spanish source strings; the app passes them through `tr()`.

## Practice of a stage
- `GET /api/look` (words) and `GET /api/sentences` (sentences) keep their shape and by default serve what suits the current stage, mixing a
  few items of the stages already passed. New optional fields only; old app builds keep working.
- `GET /api/sentences?mistakes=1`: up to 5 items (words and sentences may NOT mix: sentences only) failed lately; `GET /api/look?mistakes=1` the same for words.

## Stage test
- `POST /api/journey/test` → `{"id": "…", "kind": "look|sentences", "words|sentences": [10 items, same shape as the round], "pass": {"right": 8, "reaction_ms": 2000}}`
- Answers go to the normal endpoints with `test=<id>`; no retries count.
- `POST /api/journey/test/{id}/finish` → `{"passed": true, "right": 9, "total": 10, "avg_reaction_ms": 1500, "message": "…", "stage": {…new stage…}}`.
  Passed = ≥ 8 of 10, average reaction of the right ones < 2 s and the short chat with Brainy done during the stage. The server decides, never the app.

## Suggestion
- `POST /api/journey/suggestion` `{"id": "…", "accept": true|false}` → the journey again. Refused = not offered again for 7 days.
