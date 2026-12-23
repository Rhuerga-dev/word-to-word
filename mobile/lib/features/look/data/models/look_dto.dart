import '../../../../core/utils/json.dart';
import '../../domain/entities/look.dart';

/// GET /look and POST /look/{word} → entities.
abstract final class LookDto {
  static LookRound round(Object? json) {
    final j = asMap(json);
    return LookRound(
      words: [
        for (final w in asMaps(j['words']))
          LookWord(
            id: asInt(w['id']),
            word: asString(w['word']),
            translation: asString(w['translation']),
            picture: asString(w['picture']),
            photo: asStringOrNull(w['photo']),
            lastReactionMs: _msOrNull(w['last_reaction_ms']),
          ),
      ],
      avgReactionMs: _msOrNull(j['avg_reaction_ms']),
      seen: asInt(j['seen']),
      total: asInt(j['total']),
      slowMs: asInt(j['slow_ms'], 3000),
    );
  }

  static LookVerdict verdict(Object? json) {
    final j = asMap(json);
    return LookVerdict(
      result: LookResult.values.asNameMap()[asString(j['result'])] ?? LookResult.wrong,
      heard: asString(j['heard']),
      score: _msOrNull(j['score']),
      feedback: asString(j['feedback']),
      xp: asInt(j['xp_gained']),
    );
  }

  static int? _msOrNull(Object? v) => v == null ? null : asInt(v);
}
