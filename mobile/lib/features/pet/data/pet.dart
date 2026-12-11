import '../../../core/utils/json.dart';

/// Las zonas del cerebro de Brainy. Cada una se enciende con una cosa que TÚ haces en W2W.
enum PetRegion {
  /// Palabras aprendidas.
  words,

  /// Palabras que recuerdas bien (memoria FSRS).
  memory,

  /// Unidades del Camino completas.
  path,

  /// Días seguidos estudiando.
  habit,

  /// Las conexiones entre zonas: se encienden con todo lo demás.
  links,
}

/// Cuánto está encendida una zona: [count] de [target] → [level] de 0 a 1.
class PetSkill {
  const PetSkill({this.count = 0, this.target = 0, this.level = 0});
  final int count, target;
  final double level;

  factory PetSkill.fromJson(Map<String, dynamic> j) =>
      PetSkill(count: asInt(j['count']), target: asInt(j['target']), level: asDouble(j['level']).clamp(0, 1).toDouble());
}

/// Lo que Brainy necesita. Cada cosa se cuida estudiando.
enum PetNeed {
  /// Comida: palabras nuevas y repasos.
  food,

  /// Ánimo: jugar (Oído, hablar).
  joy,

  /// Limpieza: sin repasos ni errores pendientes.
  clean,

  /// Salud: enferma si pasa un día con hambre o con mucho desorden.
  health,
}

/// Los botones de cuidado. El servidor dice qué ejercicio toca (POST /api/pet/{name}).
enum PetAction { feed, play, clean, medicine }

/// Cómo está Brainy ahora (lo calcula el servidor con el reloj: baja aunque la app esté cerrada).
class PetCare {
  const PetCare({
    this.hearts = const {},
    this.max = 4,
    this.mood = 'ok',
    this.asleep = false,
    this.hibernating = false,
    this.sick = false,
    this.mess = 0,
    this.days = 0,
    this.leaning,
    this.form,
    this.history = const [],
    this.alerts = const [],
  });

  /// Cuándo tendrá hambre («hungry») o querrá jugar («bored»): (clave, instante). Para los avisos de Brainy.
  final List<(String, DateTime)> alerts;

  /// Corazones de cada barra, de 0 a [max].
  final Map<PetNeed, int> hearts;
  final int max;

  /// hibernating · asleep · sick · hungry · messy · bored · happy · ok
  final String mood;
  final bool asleep, hibernating, sick;

  /// Repasos y errores pendientes (su «desorden») y días distintos en que la cuidaste.
  final int mess, days;

  /// Hacia qué forma adulta va (talker · listener · scholar · balanced) y la que ya tiene de adulta.
  final String? leaning, form;

  /// Su evolución: (clave de etapa, fecha AAAA-MM-DD).
  final List<(String, String)> history;

  int of(PetNeed n) => hearts[n] ?? max;

  /// Duerme (de noche) o hiberna: ojos cerrados.
  bool get resting => asleep || hibernating;

  static PetCare? tryParse(Object? json) {
    if (json is! Map) return null;
    final j = asMap(json), needs = asMap(j['needs']);
    if (needs.isEmpty) return null;
    final max = asInt(asMap(needs['food'])['max'], 4).clamp(1, 10);
    String? text(Object? v) => v is String && v.isNotEmpty ? v : null;
    return PetCare(
      hearts: {for (final n in PetNeed.values) n: asInt(asMap(needs[n.name])['hearts'], max).clamp(0, max)},
      max: max,
      mood: asString(j['mood'], 'ok'),
      asleep: j['asleep'] == true,
      hibernating: j['hibernating'] == true,
      sick: j['sick'] == true,
      mess: asInt(j['mess']),
      days: asInt(j['days']),
      leaning: text(j['leaning']),
      form: text(j['form']),
      history: [for (final h in asMaps(j['history'])) (asString(h['stage']), asString(h['at']))],
      alerts: [
        for (final a in asMaps(j['alerts']))
          if (DateTime.tryParse(asString(a['at'])) case final at?) (asString(a['kind']), at),
      ],
    );
  }
}

/// "Talk with Brainy" (GET /api/pet → `talk`): its opening line (by mood and name) and the turns left today.
/// null with an older server: then there is no chat.
class PetTalkInfo {
  const PetTalkInfo({required this.opener, this.left = 0, this.limit = 0});
  final String opener;
  final int left, limit;

  static PetTalkInfo? tryParse(Object? json) {
    if (json is! Map) return null;
    final j = asMap(json);
    final opener = asString(j['opener']);
    if (opener.isEmpty) return null;
    return PetTalkInfo(opener: opener, left: asInt(j['left']), limit: asInt(j['limit']));
  }
}

/// «Enséñale una palabra» (GET /api/pet → `teach`): how many due words Brainy can ask about now.
/// null with an older server (or a course without it): then the button does not show.
class PetTeachInfo {
  const PetTeachInfo({this.due = 0, this.available = false});
  final int due;
  final bool available;

  bool get canAsk => available && due > 0;

  static PetTeachInfo? tryParse(Object? json) {
    if (json is! Map) return null;
    final j = asMap(json);
    return PetTeachInfo(due: asInt(j['due']), available: j['available'] == true);
  }
}

/// What Brainy remembers about the student (GET /api/pet → `memory`): short facts from the chat and the words
/// they taught it. Shown in Settings and erased with «Olvidar todo». null with an older server.
class PetMemory {
  const PetMemory({this.facts = const [], this.taught = const []});
  final List<String> facts, taught;

  bool get isEmpty => facts.isEmpty && taught.isEmpty;

  static PetMemory? tryParse(Object? json) {
    if (json is! Map) return null;
    final j = asMap(json);
    List<String> list(Object? v) => [for (final x in (v is List ? v : const [])) if (x is String && x.trim().isNotEmpty) x.trim()];
    return PetMemory(facts: list(j['facts']), taught: list(j['taught']));
  }
}

/// El estado de la mascota (GET /api/pet). Lo calcula el servidor con lo que ya aprendiste.
class PetState {
  const PetState({
    this.name = 'Brainy',
    this.named = false,
    this.welcomed = true,
    this.color,
    this.points = 0,
    this.stage = 0,
    this.stageKey = 'spark',
    this.stages = 5,
    this.stageProgress = 0,
    this.nextAt,
    this.skills = const {},
    this.care,
    this.talk,
    this.teach,
    this.memory,
  });

  final String name;

  /// ¿El alumno le puso nombre? (false = se llama «Brainy», el nombre de siempre.)
  final bool named;

  /// ¿Ya vio su nacimiento y respondió a «¿cómo me quieres llamar?»? Con un servidor viejo (no lo dice) vale true:
  /// así nunca se enseña la bienvenida donde no se podría guardar el nombre.
  final bool welcomed;

  /// El color que eligió el alumno (clave de la lista fija: blue, purple…). null = el neutro con el que nace.
  final String? color;
  final int points;

  /// Etapa actual (0 = recién nacida) de [stages] etapas.
  final int stage, stages;
  final String stageKey;

  /// Cuánto lleva de esta etapa (0–1) y los puntos que pide la siguiente (null = es la última).
  final double stageProgress;
  final int? nextAt;

  final Map<PetRegion, PetSkill> skills;

  /// Sus cuidados; null con un servidor que aún no los tiene (entonces la mascota sale como antes, sin barras).
  final PetCare? care;

  /// The chat with Brainy (opening line, turns left today); null = this server has no chat.
  final PetTalkInfo? talk;

  /// «Enséñale una palabra»: due words it can ask about; null = this server has no such exercise.
  final PetTeachInfo? teach;

  /// What Brainy remembers about the student; null = this server does not say.
  final PetMemory? memory;

  /// La misma mascota con otro nombre o color (para verla cambiar al momento, antes de que responda el servidor).
  PetState copyWith({String? name, bool? named, String? color, bool keepColor = true}) => PetState(
        name: name ?? this.name,
        named: named ?? this.named,
        welcomed: welcomed,
        color: keepColor && color == null ? this.color : color,
        points: points,
        stage: stage,
        stageKey: stageKey,
        stages: stages,
        stageProgress: stageProgress,
        nextAt: nextAt,
        skills: skills,
        care: care,
        talk: talk,
        teach: teach,
        memory: memory,
      );

  PetSkill skill(PetRegion r) => skills[r] ?? const PetSkill();
  double level(PetRegion r) => skill(r).level;
  int get pointsToNext => nextAt == null ? 0 : (nextAt! - points).clamp(0, 1 << 30);

  /// null si la respuesta no es una mascota (servidor viejo o respuesta vacía).
  static PetState? tryParse(Object? json) {
    final j = asMap(json);
    if (j['stage'] is! Map || j['regions'] is! Map) return null;
    final s = asMap(j['stage']), regions = asMap(j['regions']);
    final count = asInt(s['count'], 5).clamp(1, 12);
    return PetState(
      name: asString(j['name'], 'Brainy'),
      named: j['named'] == true,
      welcomed: j['welcomed'] != false,
      color: j['color'] is String ? j['color'] as String : null,
      points: asInt(j['points']),
      stage: asInt(s['index']).clamp(0, count - 1),
      stageKey: asString(s['key'], 'spark'),
      stages: count,
      stageProgress: asDouble(s['progress']).clamp(0, 1).toDouble(),
      nextAt: s['next'] == null ? null : asInt(s['next']),
      skills: {for (final r in PetRegion.values) r: PetSkill.fromJson(asMap(regions[r.name]))},
      care: PetCare.tryParse(j['care']),
      talk: PetTalkInfo.tryParse(j['talk']),
      teach: PetTeachInfo.tryParse(j['teach']),
      memory: PetMemory.tryParse(j['memory']),
    );
  }
}
