import '../../../../core/utils/json.dart';
import '../../../look/data/models/look_dto.dart';
import '../../../look/domain/entities/look.dart';
import '../../domain/entities/journey.dart';

/// The JSON of /journey (docs/contrato-camino.md) → entities.
abstract final class JourneyDto {
  /// Null when it is not a journey (an answer without a stage or steps must never change the screen).
  static Journey? tryParse(Object? json) {
    final j = asMap(json), today = asMap(j['today']);
    final current = _stage(j['stage']);
    final steps = [for (final s in asMaps(today['steps'])) ?_step(s)];
    if (current == null || steps.isEmpty) return null;
    return Journey(
      stage: current,
      stages: [for (final s in asMaps(j['stages'])) _row(s)],
      steps: steps,
      dayDone: asBool(today['done']),
      suggestion: _suggestion(j['suggestion']),
    );
  }

  static JourneyStage? _stage(Object? json) {
    final j = asMap(json), test = asMap(j['test']);
    if (asInt(j['number']) <= 0) return null;
    return JourneyStage(
      number: asInt(j['number']),
      from: asInt(j['from']),
      to: asInt(j['to']),
      level: asString(j['level']),
      title: asString(j['title']),
      example: asString(j['example']),
      percent: asInt(j['percent']).clamp(0, 100),
      practice: j['practice'] == 'sentences' ? LookKind.sentences : LookKind.words,
      test: StageTestInfo(unlocked: asBool(test['unlocked']), needs: [for (final n in (test['needs'] is List ? test['needs'] as List : const [])) if ('$n'.trim().isNotEmpty) '$n']),
    );
  }

  static StageRow _row(Map<String, dynamic> j) => StageRow(
        number: asInt(j['number']),
        to: asInt(j['to']),
        level: asString(j['level']),
        title: asString(j['title']),
        example: asString(j['example']),
        state: StageState.values.asNameMap()[asString(j['state'])] ?? StageState.locked,
        ready: j['ready'] != false,
      );

  /// A step this version does not know is left out.
  static JourneyStep? _step(Map<String, dynamic> j) {
    final id = StepId.values.asNameMap()[asString(j['id'])];
    if (id == null) return null;
    return JourneyStep(
      id: id,
      title: asString(j['title']),
      minutes: asInt(j['minutes']),
      done: asBool(j['done']),
      empty: asBool(j['empty']),
      topic: asString(j['topic']),
      goalTurns: asInt(j['goal_turns']),
      turns: asInt(j['turns']),
      unavailable: asBool(j['unavailable']),
      count: asInt(j['count']),
      words: j['words'] == null ? null : asInt(j['words']),
      sentences: j['sentences'] == null ? null : asInt(j['sentences']),
    );
  }

  static JourneySuggestion? _suggestion(Object? json) {
    final j = asMap(json);
    if (asString(j['id']).isEmpty || asString(j['text']).isEmpty) return null;
    return JourneySuggestion(id: asString(j['id']), text: asString(j['text']), why: asString(j['why']), action: SuggestionAction.values.asNameMap()[asString(j['action'])], accepted: asBool(j['accepted']));
  }

  static StageTest test(Object? json) {
    final j = asMap(json), id = asString(j['id']);
    return StageTest(
      id: id,
      round: j['kind'] == 'sentences' ? LookDto.sentences(j, testId: id) : LookDto.round(j, testId: id),
      passRight: asInt(asMap(j['pass'])['right'], 8),
    );
  }

  static StageTestResult testResult(Object? json) {
    final j = asMap(json);
    return StageTestResult(
      passed: asBool(j['passed']),
      right: asInt(j['right']),
      total: asInt(j['total'], 10),
      avgReactionMs: j['avg_reaction_ms'] == null ? null : asInt(j['avg_reaction_ms']),
      message: asString(j['message']),
      stage: _stage(j['stage']),
    );
  }
}
