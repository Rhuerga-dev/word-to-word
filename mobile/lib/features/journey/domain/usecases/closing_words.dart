import '../../../look/domain/entities/look.dart';
import '../entities/journey.dart';

/// What happened in one step of the sitting.
class StepResult {
  const StepResult({this.right = 0, this.total = 0, this.turns = 0, this.toRepeat = const [], this.missing = const []});
  final int right, total;

  /// talk: answers given to Brainy.
  final int turns;

  /// The words or sentences to work on, the most urgent first.
  final List<String> toRepeat;

  /// What was missing in the «almost» sentences (the server's codes).
  final List<String> missing;

  factory StepResult.ofRound(LookSummary s) => StepResult(
        right: s.right,
        total: s.turns.length,
        toRepeat: [for (final t in s.toRepeat()) t.word.word],
        missing: [for (final t in s.turns) if (t.verdict.missing != null) t.verdict.missing!],
      );
}

enum Praise { talked, right, came }

enum Tomorrow { missing, repeat, goOn }

/// The pieces worth a word at the end; the other codes of the server are explained with each sentence.
const teachablePieces = {'is', 'am', 'are', 'this', 'my', 'in', 'at', 'to', 'on', 'ing', 's', 'article', 'dont', 'doesnt', 'subject'};

/// The end of the sitting: one good thing and one thing for tomorrow, never a list of numbers.
class ClosingWords {
  const ClosingWords({required this.praise, this.right = 0, this.total = 0, this.turns = 0, required this.tomorrow, this.what = ''});
  final Praise praise;
  final int right, total, turns;
  final Tomorrow tomorrow;

  /// missing: one of [teachablePieces]. repeat: the word or sentence.
  final String what;

  factory ClosingWords.of(Map<StepId, StepResult> results) {
    final rounds = results.values.where((r) => r.total > 0);
    final right = rounds.fold(0, (a, r) => a + r.right), total = rounds.fold(0, (a, r) => a + r.total);
    final turns = results.values.fold(0, (a, r) => a + r.turns);
    // The good news: what went well for real; a bad day is never dressed up as a good one.
    final praise = total > 0 && right * 2 >= total ? Praise.right : (turns > 0 ? Praise.talked : (right > 0 ? Praise.right : Praise.came));

    final missing = [for (final r in results.values) ...r.missing.where(teachablePieces.contains)], repeat = [for (final r in results.values) ...r.toRepeat];
    final counts = <String, int>{for (final m in missing) m: missing.where((x) => x == m).length};
    final top = counts.entries.fold<MapEntry<String, int>?>(null, (best, e) => best == null || e.value > best.value ? e : best);
    final (tomorrow, what) = top != null && top.value >= 2 ? (Tomorrow.missing, top.key) : (repeat.isNotEmpty ? (Tomorrow.repeat, repeat.first) : (Tomorrow.goOn, ''));
    return ClosingWords(praise: praise, right: right, total: total, turns: turns, tomorrow: tomorrow, what: what);
  }
}
