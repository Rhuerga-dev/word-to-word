// The stage test: ten without help, and the server decides.
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:word_to_word/core/network/api_client.dart';
import 'package:word_to_word/features/journey/domain/entities/journey.dart';
import 'package:word_to_word/features/journey/presentation/screens/journey_session_page.dart';
import 'package:word_to_word/features/journey/presentation/screens/me_page.dart';
import 'package:word_to_word/features/look/domain/entities/look.dart';
import 'package:word_to_word/features/look/presentation/providers/look_providers.dart';
import 'package:word_to_word/features/look/presentation/screens/look_page.dart';

import '../support/journey_fakes.dart';

void main() {
  setUpAll(prepareApp);

  Future<JourneyApp> openTest(WidgetTester t) async {
    final a = JourneyApp(t, repo: FakeJourneyRepo(now: journeyOf(journeyJson(unlocked: true, needs: const []))));
    await a.open();
    await a.tab('Yo');
    await a.tap(find.text('Hacer la prueba'));
    await a.shot('prueba-antes');
    await a.tap(find.text('Empezar la prueba'));
    return a;
  }

  /// The two answers of the fake test.
  Future<void> answerBoth(JourneyApp a, WidgetTester t) async {
    await a.answer();
    await t.pump(const Duration(milliseconds: 1300));
    await t.pump();
    await a.answer();
    await t.pump(const Duration(milliseconds: 1300));
    await a.settle();
  }

  testWidgets('no answer, no voice, no second try; the counter runs by itself and it passes', (t) async {
    final a = await openTest(t);
    expect(find.text('1/2'), findsOneWidget);
    a.test.result = LookResult.almost;   // in normal practice this offers «Decirla completa»
    await a.answer();
    expect(find.text('Esta no. Sigue.'), findsOneWidget);
    expect(find.textContaining('dog', findRichText: true), findsNothing);
    expect(find.text('Decirla completa'), findsNothing);
    expect(find.text('Siguiente'), findsNothing);
    expect(a.audio.said, isEmpty);
    await a.shot('prueba-durante');
    await t.pump(const Duration(milliseconds: 1300));
    expect(find.text('2/2'), findsOneWidget);
    a.test.result = LookResult.right;
    a.repo
      ..verdict = StageTestResult(passed: true, right: 9, total: 10, avgReactionMs: 1500, message: '¡Aprobaste! Ahora: Tu día a día.', stage: journeyOf(journeyJson(stage: 4)).stage)
      ..now = journeyOf(journeyJson(stage: 4));
    await a.answer();
    await t.pump(const Duration(milliseconds: 1300));
    await a.settle();
    expect(a.test.answered, hasLength(2));
    expect(a.sentences.answered, isEmpty);   // they went to the test
    expect(find.text('¡Pasaste de etapa!'), findsOneWidget);
    expect(find.text('¡Aprobaste! Ahora: Tu día a día.'), findsOneWidget);
    expect(find.text('9 de 10 bien · reacción 1,5 s'), findsOneWidget);
    await a.shot('prueba-pasada');
    await a.tap(find.text('Volver a Hoy'));
    expect(find.text('Etapa 4 · Tu día a día'), findsOneWidget);
    await a.close();
    expect(t.takeException(), isNull);
  });

  testWidgets('not passed: kind, what to practise and again whenever', (t) async {
    final a = await openTest(t);
    a.repo.verdict = const StageTestResult(passed: false, right: 6, total: 10, avgReactionMs: 2300, message: 'Acertaste 6 de 10 y hacen falta 8. Practica un poco y repítela cuando quieras.');
    await a.answer();
    await t.pump(const Duration(milliseconds: 1300));
    await t.pump(const Duration(milliseconds: 500));
    await t.pump(LookController.skipSentenceAfter);
    await t.tap(find.text('No la sé'));   // it counts for the test too
    await t.pump();
    await t.pump();
    expect(a.test.skipped, hasLength(1));
    await t.pump(const Duration(milliseconds: 1300));
    await a.settle();
    expect(find.text('Casi. Todavía no.'), findsOneWidget);
    expect(find.textContaining('Practica un poco y repítela'), findsOneWidget);
    await a.shot('prueba-no-pasada');
    await a.tap(find.text('Practicar ahora'));
    expect(find.byType(JourneySessionPage), findsOneWidget);
    expect(a.sentences.rounds, 1);
    await a.tap(find.byTooltip('Dejarlo por ahora'));
    expect(find.byType(MePage), findsOneWidget);
    await a.close();
  });

  testWidgets('the result cannot be read: the answers are safe and it asks again', (t) async {
    final a = await openTest(t);
    a.repo.finishError = ApiException('Sin conexión.');
    await answerBoth(a, t);
    expect(find.text('Tus respuestas están guardadas'), findsOneWidget);
    a.repo
      ..finishError = null
      ..verdict = const StageTestResult(passed: false, right: 7, total: 10);
    await a.tap(find.text('Reintentar'));
    expect(a.repo.finishes, 2);
    expect(find.text('Casi. Todavía no.'), findsOneWidget);
    expect(find.text('Practica un poco y repítela cuando quieras.'), findsOneWidget);
    await a.close();
  });

  testWidgets('it expired in the middle (404): another one can be started; already finished (422): it says so', (t) async {
    final a = await openTest(t);
    a.test.answerError = ApiException('Esa prueba ya caducó.', 404);
    await a.answer();
    await a.settle();
    expect(find.text('Esta prueba caducó'), findsOneWidget);
    a.test.answerError = null;
    await a.tap(find.text('Empezar otra'));
    expect(a.repo.tests, 2);
    expect(find.text('1/2'), findsOneWidget);
    a.repo.finishError = ApiException('Esa prueba ya terminó.', 422);
    await answerBoth(a, t);
    expect(find.text('Esta prueba ya terminó'), findsOneWidget);
    await a.tap(find.text('Volver'));
    expect(find.byType(MePage), findsOneWidget);
    expect(t.takeException(), isNull);
    await a.close();
  });

  testWidgets('without the chat it is not started, wherever it is opened from', (t) async {
    final a = JourneyApp(t, repo: FakeJourneyRepo(now: journeyOf(journeyJson(unlocked: true, needs: const ['Habla un rato con Brainy'], suggestion: true, action: 'test'))));
    await a.open();
    await a.tap(find.text('Sí, hagámoslo'));
    expect(find.text('Antes de la prueba te falta:'), findsOneWidget);
    expect(find.text('Empezar la prueba'), findsNothing);
    await a.tap(find.text('Hablar con Brainy'));
    expect(find.byType(JourneySessionPage), findsOneWidget);
    expect(a.repo.tests, 0);
    await a.close();
  });

  testWidgets('a sentence with a hint: under the picture, from a moment before it comes', (t) async {
    const round = LookRound(kind: LookKind.sentences, words: [LookWord(id: 0, key: 'k', word: 'She is happy.', translation: '', picture: '👩😊', hint: 'Habla de ella: ¿cómo está?')]);
    final a = JourneyApp(t);
    a.sentences.fixed = round;
    await a.open(size: const Size(320, 568));
    await a.tab('Practicar');
    await a.tap(find.text('Frases'));
    expect(find.byType(LookPage), findsOneWidget);
    expect(find.text(round.words.first.hint!), findsNothing);
    expect(find.text('Verás un dibujo y una pista. Di la frase completa en inglés.'), findsOneWidget);
    await t.tap(find.text('Empezar'));
    await t.pump();
    await t.pump();
    expect(find.text(round.words.first.hint!), findsOneWidget);
    await t.pump(const Duration(milliseconds: 500));
    await t.pump();
    expect(t.getTopLeft(find.byKey(const Key('look-hint'))).dy, greaterThanOrEqualTo(t.getBottomLeft(find.byKey(const Key('look-picture'))).dy));
    await a.shot('frase-con-pista');
    expect(t.takeException(), isNull);
    await a.close();
  });

  test('what was missing is marked only where it can be placed', () {
    expect(missingWords('The dog is running.', 'is'), {2});
    expect(missingWords('The dog is running.', 'ing'), {3});
    expect(missingWords('The dog is running.', 'subject'), {0, 1});
    expect(missingWords('I am tired.', 'am'), {1});
    expect(missingWords("I don't work.", 'dont'), {1});
    expect(missingWords('This is my car.', 'my'), {2});
    expect(missingWords('It is a dog.', 'article'), {2});
    expect(missingWords('The boy is in the car.', 'article'), isEmpty);   // which one?
    for (final code in ['s', 'verb', 'no-s', 'no-be', 'subject', 'ing', 'key', null]) {
      expect(missingWords('I work in Miami.', code), isEmpty, reason: '$code');
    }
  });
}
