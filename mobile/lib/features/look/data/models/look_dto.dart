import '../../../../core/utils/json.dart';
import '../../domain/entities/look.dart';

/// GET /look and POST /look/{word} → entities.
abstract final class LookDto {
  static LookRound round(Object? json, {String? testId}) {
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
            hint: _textOrNull(w['hint']),
            lastReactionMs: _msOrNull(w['last_reaction_ms']),
          ),
      ],
      avgReactionMs: _msOrNull(j['avg_reaction_ms']),
      seen: asInt(j['seen']),
      total: asInt(j['total']),
      slowMs: asInt(j['slow_ms'], 3000),
      testId: testId,
    );
  }

  /// GET /sentences.
  static LookRound sentences(Object? json, {String? testId}) {
    final j = asMap(json), list = asMaps(j['sentences']);
    return LookRound(
      kind: LookKind.sentences,
      words: [
        for (final (i, s) in list.indexed)
          LookWord(
            id: i,
            key: asString(s['key']),
            word: asString(s['text']),
            translation: asString(s['translation']),
            // Stages 2 and 4 of the path have no clip: a photo or an emoji, and a hint.
            picture: _textOrNull(s['picture']) ?? '🎬',
            photo: _textOrNull(s['clip']) ?? _textOrNull(s['photo']),
            hint: _textOrNull(s['hint']),
            lastReactionMs: _msOrNull(s['last_reaction_ms']),
          ),
      ],
      avgReactionMs: _msOrNull(j['avg_reaction_ms']),
      slowMs: asInt(j['slow_ms'], 4000),
      testId: testId,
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
      missing: asStringOrNull(j['missing']),
    );
  }

  static String? _textOrNull(Object? v) => v is String && v.trim().isNotEmpty ? v.trim() : null;

  static int? _msOrNull(Object? v) => v == null ? null : asInt(v);
}
