// «Empezar»: the four steps one after another, with the real screens and a fake microphone.
import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:word_to_word/core/network/api_client.dart';
import 'package:word_to_word/core/services/audio_service.dart';
import 'package:word_to_word/features/journey/presentation/providers/journey_session_providers.dart';
import 'package:word_to_word/features/journey/presentation/screens/journey_today_page.dart';
import 'package:word_to_word/features/look/domain/entities/look.dart';
import 'package:word_to_word/features/session/data/word_card.dart';
import 'package:word_to_word/features/session/presentation/exercises/mistake_exercise.dart';

import '../support/journey_fakes.dart';

void main() {
  setUpAll(prepareApp);

  final mic = find.byKey(const ValueKey('brainy-mic')), next = find.byKey(const ValueKey('talk-done'));
  void serverSays(JourneyApp a, Set<String> done, {bool mistakes = true, int turns = 0, bool resting = false, (int, int) failed = (0, 3)}) =>
      a.repo.now = journeyOf(journeyJson(done: done, mistakes: mistakes, turns: turns, resting: resting, failed: failed));

  testWidgets('the whole sitting: images → sentences → Brainy → mistakes → Listo → Hoy', (t) async {
    final a = JourneyApp(t);
    await a.open();
    await a.tap(find.text('Empezar'));
    expect(find.text('Imágenes'), findsOneWidget);
    expect(find.text('Paso 1 de 4'), findsOneWidget);
    await a.shot('sesion-imagenes');

    serverSays(a, {'images'});
    await a.playRound();
    expect(a.words.answered, ['car', 'train']);
    expect(find.text('Volverán a salir'), findsNothing);   // it hands over: no summary in between
    expect(find.text('Bien.'), findsOneWidget);
    expect(find.text('Ahora, frases'), findsOneWidget);
    await a.shot('transicion');

    await t.pump(SittingController.handoverTime);   // by itself
    await a.settle(2);
    expect(find.text('Paso 2 de 4'), findsOneWidget);
    serverSays(a, {'images', 'sentences'});
    await a.playRound();
    expect(a.sentences.answered, hasLength(2));
    expect(find.text('Ahora, úsalo con Brainy'), findsOneWidget);
    await a.tap(find.text('Seguir'));   // or with the button

    expect(find.text('Qué está pasando a tu alrededor'), findsOneWidget);
    expect(find.text('Respuesta 0 de 2'), findsOneWidget);
    expect(next, findsNothing);
    await a.shot('sesion-brainy');
    a.talk.onTurn = (n) => serverSays(a, {'images', 'sentences', if (n == 2) 'talk'}, turns: n);
    await a.tap(mic);
    expect(find.text('Respuesta 1 de 2'), findsOneWidget);
    await a.tap(mic);
    expect(find.text('¡Muy bien! Ya lo usaste.'), findsOneWidget);
    await a.shot('sesion-brainy-hecho');
    await a.tap(next);
    expect(a.talk.finished, 1);   // the speaking session is closed
    expect(find.text('Ahora, lo que fallaste'), findsOneWidget);
    await a.tap(find.text('Seguir'));

    expect(find.text('Paso 4 de 4'), findsOneWidget);
    serverSays(a, {'images', 'sentences', 'talk', 'mistakes'});
    await a.playRound();
    expect((a.failedSentences.rounds, a.sentences.rounds, a.sentences.answered.length), (1, 1, 4));
    expect(find.text('Listo'), findsOneWidget);
    expect(find.text('Dijiste bien 6 de 6.'), findsOneWidget);
    expect(find.text('Mañana seguimos desde aquí.'), findsOneWidget);
    await a.shot('sesion-listo');
    await a.tap(find.text('Volver a Hoy'));
    expect(find.byType(JourneyTodayPage), findsOneWidget);
    expect(find.text('Listo por hoy'), findsOneWidget);
    await a.close();
    expect(t.takeException(), isNull);
  });

  testWidgets('it goes on where it was, and with no mistakes the last step is skipped', (t) async {
    final a = JourneyApp(t);
    serverSays(a, {'images', 'sentences'}, mistakes: false, turns: 1);
    await a.open();
    await a.tap(find.text('Seguir'));
    expect(find.text('Paso 3 de 3'), findsOneWidget);
    expect(find.text('Respuesta 1 de 2'), findsOneWidget);   // the answer given before still counts
    a.talk.onTurn = (_) => serverSays(a, {'images', 'sentences', 'talk'}, mistakes: false, turns: 2);
    await a.tap(mic);
    await a.tap(next);
    expect(find.text('Listo'), findsOneWidget);
    expect(find.text('Hablaste 1 vez con Brainy en inglés.'), findsOneWidget);
    expect(a.failedSentences.rounds + a.failedWords.rounds, 0);
    await a.close();
  });

  testWidgets('answers too short for the server: it says how, and there is always a way on', (t) async {
    final a = JourneyApp(t);
    serverSays(a, {'images', 'sentences'});
    await a.open();
    await a.tap(find.text('Seguir'));
    await a.tap(mic);
    await a.tap(mic);
    expect(find.text('Respuesta 0 de 2'), findsOneWidget);
    expect(find.text('Con frases de dos palabras o más.'), findsOneWidget);
    await a.tap(next);
    expect(find.text('Ahora, lo que fallaste'), findsOneWidget);
    await a.close();
  });

  testWidgets('Brainy rests today: its step is skipped and it is said once, kindly', (t) async {
    final a = JourneyApp(t);
    serverSays(a, {'images'}, resting: true);
    await a.open();
    await a.tap(find.text('Seguir'));
    serverSays(a, {'images', 'sentences'}, resting: true);
    await a.playRound();
    expect(find.text('Ahora, lo que fallaste'), findsOneWidget);
    expect(find.text('Brainy descansa hoy. Mañana hablas con él.'), findsOneWidget);
    await a.close();
  });

  testWidgets('mistakes of the two kinds: one round after the other, as many as the server asks for', (t) async {
    final a = JourneyApp(t);
    a.failedWords.empty = false;
    serverSays(a, {'images', 'sentences', 'talk'}, failed: (2, 2));   // count = 3
    await a.open();
    await a.tap(find.text('Seguir'));
    await a.playRound();
    expect(find.text('1/1'), findsOneWidget);   // 2 sentences and then 1 picture
    await a.answer(first: true);
    await t.pump(const Duration(milliseconds: 1300));
    await a.settle();
    expect((a.sentences.answered.length, a.words.answered.length), (2, 1));
    expect(find.text('Dijiste bien 3 de 3.'), findsOneWidget);
    await a.close();

    // Only pictures pending: the sentences are not even asked for.
    final b = JourneyApp(t);
    b.failedWords.empty = false;
    serverSays(b, {'images', 'sentences', 'talk'}, failed: (3, 0));
    await b.open();
    await b.tap(find.text('Seguir'));
    expect((b.failedWords.rounds, b.failedSentences.rounds), (1, 0));
    await b.close();
  });

  testWidgets('no mistakes after all: it says so', (t) async {
    final a = JourneyApp(t);
    a.failedSentences.empty = true;
    serverSays(a, {'images', 'sentences', 'talk'});
    await a.open();
    await a.tap(find.text('Seguir'));
    expect(find.text('No tienes nada que repetir. ¡Bien!'), findsOneWidget);
    await a.tap(find.text('Seguir'));
    expect(find.text('Listo'), findsOneWidget);
    await a.close();
  });

  testWidgets('leaving in the middle: the mic closes, and Hoy asks what is done', (t) async {
    final a = JourneyApp(t);
    await a.open();
    await a.tap(find.text('Empezar'));
    await t.tap(find.text('Empezar'));
    await t.pump(const Duration(milliseconds: 600));
    expect(a.audio.rec!.isCompleted, isFalse);
    final before = a.repo.fetches;
    serverSays(a, {'images'});
    await a.tap(find.byTooltip('Dejarlo por ahora'));
    expect(a.audio.rec!.isCompleted, isTrue);
    expect(a.words.answered, isEmpty);
    expect(a.repo.fetches, greaterThan(before));
    expect(find.text('Seguir'), findsOneWidget);
    await a.close();
    expect(t.takeException(), isNull);
  });

  testWidgets('leaving Brainy while it listens closes the mic too', (t) async {
    final a = JourneyApp(t);
    serverSays(a, {'images', 'sentences'});
    a.voice.hold = Completer();
    await a.open();
    await a.tap(find.text('Seguir'));
    await a.tap(mic);
    expect(find.textContaining('Te escucho'), findsOneWidget);
    await a.tap(find.byTooltip('Dejarlo por ahora'));
    expect(a.voice.stopped, 1);
    expect(a.audio.voiceStopped, greaterThan(0));
    expect(a.talk.sent, isEmpty);
    expect(t.takeException(), isNull);
    await a.close();
  });

  testWidgets('and leaving the exercise of a chat mistake while it records', (t) async {
    final audio = FakeAudio();
    await t.pumpWidget(ProviderScope(
      overrides: [audioProvider.overrideWithValue(audio)],
      child: MaterialApp(home: Scaffold(body: MistakeExercise(mistake: const Mistake(id: 1, said: 'a', correct: 'b'), onDone: (_) {}))),
    ));
    await t.tap(find.bySemanticsLabel('Hablar'));
    await t.pump();
    expect(audio.rec!.isCompleted, isFalse);
    await t.pumpWidget(const SizedBox());
    await t.pump(const Duration(seconds: 1));
    expect(audio.rec!.isCompleted, isTrue);
    expect(t.takeException(), isNull);
  });

  testWidgets('a step the server does not count as done is not repeated in a loop; a lost connection does not stop it', (t) async {
    final a = JourneyApp(t);
    await a.open();
    await a.tap(find.text('Empezar'));
    a.repo.error = ApiException('Sin conexión');
    a.words.result = LookResult.wrong;
    await a.answer(first: true);
    await a.tap(find.text('Siguiente'));
    await a.answer();
    await a.tap(find.text('Siguiente'));
    expect(find.text('Ahora, frases'), findsOneWidget);
    await a.close();
  });

  testWidgets('Brainy is not there, or it gets tired: the class goes on', (t) async {
    final a = JourneyApp(t, noPet: true);
    serverSays(a, {'images', 'sentences'});
    await a.open();
    await a.tap(find.text('Seguir'));
    expect(find.text('Brainy no puede hablar ahora.'), findsOneWidget);
    await a.tap(find.text('Seguir sin hablar'));
    expect(find.text('Ahora, lo que fallaste'), findsOneWidget);
    await a.close();

    final b = JourneyApp(t, pet: petState(left: 0));
    serverSays(b, {'images', 'sentences'});
    await b.open();
    await b.tap(find.text('Seguir'));
    expect(find.text('Brainy está cansado, vuelve mañana.'), findsOneWidget);
    await b.tap(next);
    expect(find.text('Ahora, lo que fallaste'), findsOneWidget);
    await b.close();
  });

  testWidgets('no internet inside a step: it says so and can be tried again', (t) async {
    final a = JourneyApp(t);
    a.words.error = ApiException('Sin conexión. Revisa tu internet.');
    await a.open();
    await a.tap(find.text('Empezar'));
    expect(find.text('Sin conexión. Revisa tu internet.'), findsOneWidget);
    a.words.error = null;
    await a.tap(find.text('Reintentar'));
    expect(find.text('1/2'), findsOneWidget);
    await a.close();
  });

  testWidgets('small phone and very large text', (t) async {
    final a = JourneyApp(t);
    await a.open(size: const Size(320, 568), textScale: 2);
    await a.tap(find.text('Empezar'));
    serverSays(a, {'images', 'sentences'});
    await a.playRound();
    await a.shot('transicion-320');
    expect(t.takeException(), isNull);
    await a.tap(find.text('Seguir'));
    await a.shot('sesion-brainy-320');
    await expectLater(t, meetsGuideline(iOSTapTargetGuideline));
    expect(t.takeException(), isNull);
    await a.close();
  });
}
