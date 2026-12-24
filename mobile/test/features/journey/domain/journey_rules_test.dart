import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:word_to_word/core/l10n/strings_en.dart';
import 'package:word_to_word/core/l10n/tr.dart';
import 'package:word_to_word/features/journey/domain/entities/journey.dart';
import 'package:word_to_word/features/journey/domain/usecases/closing_words.dart';
import 'package:word_to_word/features/journey/domain/usecases/next_step.dart';
import 'package:word_to_word/features/journey/presentation/widgets/journey_texts.dart';
import 'package:word_to_word/features/look/domain/entities/look.dart';

import '../support/journey_fakes.dart';

void main() {
  test('the next step: in order, without the done, the empty and the tried ones', () {
    expect(nextStep(journeyOf(journeyJson()))!.id, StepId.images);
    expect(nextStep(journeyOf(journeyJson(done: {'images'})))!.id, StepId.sentences);
    expect(nextStep(journeyOf(journeyJson(done: {'images'})), tried: {StepId.sentences})!.id, StepId.talk);
    expect(nextStep(journeyOf(journeyJson(done: {'images', 'sentences', 'talk'}, mistakes: false))), isNull);
    // «Otra ronda»: that one, also when it is done, and only once.
    final all = journeyOf(journeyJson(done: {'images', 'sentences', 'talk', 'mistakes'}));
    expect(nextStep(all, only: {StepId.sentences})!.id, StepId.sentences);
    expect(nextStep(all, only: {StepId.sentences}, tried: {StepId.sentences}), isNull);
  });

  test('the day: fresh, half done (also in the middle of the chat) and done', () {
    expect(journeyOf(journeyJson()).status, DayStatus.fresh);
    expect(journeyOf(journeyJson(mistakes: false)).status, DayStatus.fresh);   // an empty step is not something you did
    expect(journeyOf(journeyJson(done: {'images'})).status, DayStatus.halfway);
    expect(journeyOf(journeyJson(turns: 1)).status, DayStatus.halfway);
    expect(journeyOf(journeyJson(done: {'images', 'sentences', 'talk'}, mistakes: false)).status, DayStatus.done);
  });

  test('on another day the ticks are gone, but not what was empty', () {
    final j = journeyOf(journeyJson(done: {'images', 'sentences', 'talk'}, mistakes: false, turns: 2)).onNewDay();
    expect(j.status, DayStatus.fresh);
    expect([for (final s in j.steps) (s.done, s.empty, s.turns)], [(false, false, 0), (false, false, 0), (false, false, 0), (true, true, 0)]);
    expect(j.stage.number, 3);
    // Brainy was resting that day; today, who knows.
    final talk = journeyOf(journeyJson(resting: true)).onNewDay().steps[2];
    expect((talk.pending, talk.unavailable), (true, false));
  });

  test('the end: one good thing that is true and one thing for tomorrow', () {
    String both(Map<StepId, StepResult> r) => '${praiseText(ClosingWords.of(r))} | ${tomorrowText(ClosingWords.of(r))}';
    expect(both({StepId.images: const StepResult(right: 8, total: 10, toRepeat: ['spoon']), StepId.talk: const StepResult(turns: 4)}), 'Dijiste bien 8 de 10. | Mañana, otra vez: «spoon».');
    expect(both({StepId.sentences: const StepResult(right: 2, total: 10, missing: ['is', 'ing', 'is'], toRepeat: ['He is walking.']), StepId.talk: const StepResult(turns: 1)}), 'Hablaste 1 vez con Brainy en inglés. | Mañana, fíjate en decir «is».');
    expect(both({StepId.sentences: const StepResult(right: 0, total: 5, missing: ['ing', 'ing'])}), 'Viniste a hablar inglés. Eso es lo que más cuenta. | Mañana, fíjate en decir «-ing».');
    expect(both({StepId.sentences: const StepResult(right: 5, total: 5, missing: ['subject', 'subject'])}), contains('quién lo hace'));
    expect(both({StepId.sentences: const StepResult(right: 5, total: 5, missing: ['s', 's'])}), contains('he works'));
    // Codes that say nothing on their own are left out.
    expect(both({StepId.sentences: const StepResult(right: 5, total: 8, missing: ['no-be', 'no-be', 'verb'], toRepeat: ['I work.'])}), contains('«I work.»'));
    expect(both(const {}), 'Viniste a hablar inglés. Eso es lo que más cuenta. | Mañana seguimos desde aquí.');
  });

  test('a round becomes a result: failed first, and what was missing', () {
    LookTurn turn(String w, LookResult r, [String? missing]) => LookTurn(LookWord(id: 1, word: w, translation: '', picture: ''), LookVerdict(result: r, missing: missing), const LookTiming());
    final r = StepResult.ofRound(LookSummary([turn('a', LookResult.right), turn('b', LookResult.almost, 'is')]));
    expect([r.right, r.total, r.toRepeat, r.missing], [1, 2, ['b'], ['is']]);
  });

  test('every text of the path is also in English', () {
    final texts = <String>{};
    for (final f in Directory('lib/features/journey').listSync(recursive: true).whereType<File>()) {
      for (final m in RegExp(r"\btrn?\((?:[\w.]+, )?'([^']+)'(?:, '([^']+)')?").allMatches(f.readAsStringSync())) {
        texts.addAll([m.group(1)!, ?m.group(2)]);
      }
    }
    expect(texts.length, greaterThan(60));
    // The Spanish strings the server sends.
    final j = journeyOf(journeyJson());
    texts.addAll([for (final s in j.stages) s.title, for (final s in j.steps) ...[s.title, s.topic], 'Habla un rato con Brainy'].where((x) => x.isNotEmpty));
    expect([for (final x in texts) if (!stringsEn.containsKey(x)) x], isEmpty);
    Lang.english = true;
    addTearDown(() => Lang.english = false);
    expect(stageLine(j.stage), 'Stage 3 · Say what is happening');
  });
}
