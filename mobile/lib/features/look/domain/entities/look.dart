/// «Mira y dilo»: a picture, no text, and you say the word in English. Pure Dart.
library;

/// One picture of the round. [lastReactionMs] = how long it took the last time you got it right.
class LookWord {
  const LookWord({required this.id, required this.word, required this.translation, required this.picture, this.photo, this.lastReactionMs, this.key = '', this.hint});
  final int id;

  /// Sentences only: its name on the server. [word] is then the whole sentence and [photo] the clip.
  final String key;
  final String word, translation;

  /// The emoji; [photo] = the address of a real photo, when there is one.
  final String picture;
  final String? photo;
  final int? lastReactionMs;

  /// What to say it about, when the picture alone is not clear (shown under it).
  final String? hint;
}

/// Name a picture, or say what is happening in a clip.
enum LookKind { words, sentences }

class LookRound {
  const LookRound({this.kind = LookKind.words, required this.words, this.avgReactionMs, this.seen = 0, this.total = 0, this.slowMs = 3000, this.testId});
  final LookKind kind;
  final List<LookWord> words;

  /// Your mean reaction before this round (null the first time).
  final int? avgReactionMs;
  final int seen, total, slowMs;

  /// The stage test this round belongs to: no help and no second tries. Null = normal practice.
  final String? testId;
  bool get isTest => testId != null;
}

/// almost = a sentence with one thing missing.
enum LookResult { right, almost, wrong, skipped, silent }

/// The server's verdict on one answer.
class LookVerdict {
  const LookVerdict({required this.result, this.heard = '', this.score, this.feedback = '', this.xp = 0, this.missing});
  final LookResult result;
  final String heard, feedback;

  /// almost: is | ing | subject.
  final String? missing;

  /// Pronunciation 0-100; null when it was wrong or could not be scored.
  final int? score;
  final int xp;
}

/// When the voice starts and ends inside a recording (milliseconds from its beginning).
class SpeechSpan {
  const SpeechSpan(this.startMs, this.endMs);
  final int startMs, endMs;
  int get lengthMs => endMs - startMs;
}

/// How fast the word came out: from the picture to your voice, and from your first sound to the last.
class LookTiming {
  const LookTiming({this.reactionMs, this.speakMs});
  final int? reactionMs, speakMs;

  /// Nobody names a picture faster than this: an earlier sound is noise or a word said before looking.
  static const earliestMs = 150;

  factory LookTiming.from(SpeechSpan? span, {required int pictureAtMs}) {
    if (span == null) return const LookTiming();
    final reaction = span.startMs - pictureAtMs;
    return reaction < earliestMs ? const LookTiming() : LookTiming(reactionMs: reaction, speakMs: span.lengthMs);
  }
}

enum LookSpeed { instant, thinking, slow }

LookSpeed speedOf(int reactionMs, {int slowMs = 3000}) =>
    reactionMs <= 1500 ? LookSpeed.instant : (reactionMs <= slowMs ? LookSpeed.thinking : LookSpeed.slow);

/// One finished picture of the round.
class LookTurn {
  const LookTurn(this.word, this.verdict, this.timing, {this.retried = false});

  /// Said again after seeing the sentence: right, but its time means nothing.
  final bool retried;
  final LookWord word;
  final LookVerdict verdict;
  final LookTiming timing;
  bool get right => verdict.result == LookResult.right;
}

/// The numbers of the end screen.
class LookSummary {
  LookSummary(this.turns, {this.before});
  final List<LookTurn> turns;

  /// Mean reaction before the round.
  final int? before;

  int get right => turns.where((t) => t.right).length;
  int get xp => turns.fold(0, (a, t) => a + t.verdict.xp);

  int? get avgReactionMs {
    final ms = [for (final t in turns) if (t.right && t.timing.reactionMs != null) t.timing.reactionMs!];
    return ms.isEmpty ? null : (ms.reduce((a, b) => a + b) / ms.length).round();
  }

  /// The ones to work on: failed first, then the slowest.
  List<LookTurn> toRepeat({int slowMs = 3000}) => [
        ...turns.where((t) => !t.right),
        ...(turns.where((t) => t.right && (t.timing.reactionMs ?? 0) > slowMs).toList()..sort((a, b) => b.timing.reactionMs!.compareTo(a.timing.reactionMs!))),
      ];
}
