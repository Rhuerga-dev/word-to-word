import 'dart:async';
import 'dart:io';
import 'dart:typed_data';
import 'dart:ui' as ui;

import 'package:flutter/rendering.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:word_to_word/core/network/api_client.dart';
import 'package:word_to_word/core/services/audio_service.dart';
import 'package:word_to_word/core/theme/app_theme.dart';
import 'package:word_to_word/features/look/domain/entities/look.dart';
import 'package:word_to_word/features/look/domain/repositories/look_repository.dart';
import 'package:word_to_word/features/look/presentation/providers/look_providers.dart';
import 'package:word_to_word/features/look/presentation/providers/photo_loader.dart';
import 'package:word_to_word/features/look/presentation/screens/look_page.dart';

import '../../../support/test_fonts.dart';
import '../domain/find_speech_test.dart' show wav;

const _shots = String.fromEnvironment('LOOK_SHOTS');

class _Audio extends AppAudio {
  _Audio() : super(Api());
  Completer<Recording>? rec;
  Recording? onStop;
  final said = <String>[];
  @override
  Future<void> say(String text, {String lang = 'en', bool slow = false}) async => said.add(text);
  @override
  Future<void> stopVoice() async {}
  @override
  void stopRecording() => rec != null && !rec!.isCompleted ? rec!.complete(onStop ?? Recording(Uint8List(0), false, 0)) : null;
  @override
  Future<Recording> record({int maxMs = 6000, int silenceMs = 1200, void Function()? onVoice, void Function()? onReady, int quietMs = 0}) {
    rec = Completer();
    onReady?.call();
    return rec!.future;
  }
}

const _clips = LookRound(kind: LookKind.sentences, slowMs: 4000, words: [
  LookWord(id: 0, key: 'the-dog-is-running', word: 'The dog is running.', translation: 'El perro está corriendo.', picture: '🎬'),
  LookWord(id: 1, key: 'he-is-walking', word: 'He is walking.', translation: 'Él está caminando.', picture: '🎬'),
]);

class _Repo implements LookRepository {
  LookResult result = LookResult.right;
  final times = <LookTiming>[];
  int skips = 0;
  LookRound? sentences;
  String? photo;
  Completer<void>? hold;
  @override
  Future<LookRound> round() async => sentences ?? LookRound(avgReactionMs: 2400, total: 253, words: [
        LookWord(id: 1, word: 'car', translation: 'coche', picture: '🚗', photo: photo, lastReactionMs: 2100),
        const LookWord(id: 2, word: 'train', translation: 'tren', picture: '🚆'),
      ]);
  @override
  Future<LookVerdict> answer(LookWord word, Uint8List wav, LookTiming timing) async {
    times.add(timing);
    if (hold != null) await hold!.future;
    if (word.key.isNotEmpty) {
      return LookVerdict(result: result, missing: result == LookResult.almost ? 'is' : null, feedback: result == LookResult.almost ? 'Casi. Te faltó «is».' : '¡Muy bien!', score: result == LookResult.right ? 93 : null);
    }
    return LookVerdict(result: result, heard: result == LookResult.right ? word.word : 'table', score: result == LookResult.right ? 88 : null,
        feedback: result == LookResult.right ? '¡Bien! Dijiste «${word.word}».' : 'No era esa. La palabra es «${word.word}» (${word.translation}).', xp: 1);
  }

  @override
  Future<LookVerdict> skip(LookWord word) async {
    skips++;
    return LookVerdict(result: LookResult.skipped, feedback: 'Es «${word.word}» (${word.translation}).');
  }
}

void main() {
  setUpAll(useTestFonts);
  final boundary = GlobalKey();

  Future<(_Audio, _Repo)> pump(WidgetTester t, {PhotoLoader? photos, LookKind kind = LookKind.words}) async {
    t.view.physicalSize = const Size(1080, 2200);
    t.view.devicePixelRatio = 2.625;
    addTearDown(t.view.reset);
    final audio = _Audio(), repo = _Repo()..sentences = kind == LookKind.words ? null : _clips..photo = photos == null ? null : 'https://x.test/car.jpg';
    await t.pumpWidget(ProviderScope(
      overrides: [audioProvider.overrideWithValue(audio), lookRepositoryProvider(kind).overrideWithValue(repo), if (photos != null) photoLoaderProvider.overrideWithValue(photos)],
      child: RepaintBoundary(key: boundary, child: MaterialApp(theme: W.theme(), debugShowCheckedModeBanner: false, home: LookPage(kind: kind))),
    ));
    await t.pump();
    await t.pump();
    return (audio, repo);
  }

  Future<void> shot(WidgetTester t, String name) async {
    if (_shots.isEmpty) return;
    await t.runAsync(() async {
      final img = await (boundary.currentContext!.findRenderObject()! as RenderRepaintBoundary).toImage(pixelRatio: 1.5);
      File('$_shots/$name.png').writeAsBytesSync((await img.toByteData(format: ui.ImageByteFormat.png))!.buffer.asUint8List());
    });
  }

  Future<void> start(WidgetTester t) async {
    await t.pump(LookController.pause);
    await t.pump();
  }

  testWidgets('the picture comes after the pause, the times are measured and it goes on by itself', (t) async {
    final (audio, repo) = await pump(t);
    expect(find.byKey(const Key('look-picture')), findsNothing);
    expect(find.text('coche'), findsNothing);
    await shot(t, '1-start');
    await t.tap(find.text('Empezar'));
    await t.pump();
    expect(find.byKey(const Key('look-picture')), findsNothing);   // the mic is open, no picture yet
    await start(t);
    expect(find.text('🚗'), findsOneWidget);
    expect(find.text('car'), findsNothing);
    await shot(t, '2-picture');

    audio.rec!.complete(Recording(wav([(1700, 0), (400, .3), (700, 0)]), true, 2800));
    await t.pump();
    await t.pump();
    expect(repo.times.single.reactionMs, closeTo(1700, 60));   // the test clock does not run between onReady and the frame
    expect(repo.times.single.speakMs, closeTo(400, 30));
    expect(find.text('car'), findsOneWidget);
    expect(find.text('0,4 s'), findsOneWidget);
    expect(find.text('88'), findsOneWidget);
    expect(find.textContaining('la última vez: 2,1 s'), findsOneWidget);
    expect(audio.said, ['car']);
    await shot(t, '3-right');
    await t.pump(const Duration(milliseconds: 1300));
    await start(t);
    expect(find.text('🚆'), findsOneWidget);   // next one, no tap

    repo.result = LookResult.wrong;
    audio.rec!.complete(Recording(wav([(900, 0), (400, .3), (700, 0)]), true, 2000));
    await t.pump();
    await t.pump();
    expect(find.text('Oí: «table»'), findsOneWidget);
    expect(find.text('Reacción'), findsNothing);
    await shot(t, '4-wrong');
    await t.pump(const Duration(seconds: 5));
    expect(find.text('Siguiente'), findsOneWidget);   // wrong: it waits for you
    await t.tap(find.text('Siguiente'));
    await t.pump();
    expect(find.text('1/2'), findsOneWidget);
    expect(find.text('fallada'), findsOneWidget);
    expect(find.textContaining('Más rápido que antes'), findsOneWidget);
    await shot(t, '5-end');
  });

  testWidgets('«No la sé» shows the word; silence asks again and sends nothing', (t) async {
    final (audio, repo) = await pump(t);
    await t.tap(find.text('Empezar'));
    await start(t);
    audio.rec!.complete(Recording(wav([(3000, 0)]), true, 3000));   // «heard» something, but there is no voice in it
    await t.pump();
    await t.pump();
    expect(find.text('No te oí. Dilo un poco más alto.'), findsOneWidget);
    expect(repo.times, isEmpty);
    await t.tap(find.text('Otra vez'));
    await start(t);
    expect(find.text('No la sé'), findsNothing);   // not where «Siguiente» was a moment ago
    await t.pump(LookController.skipAfter);
    await t.tap(find.text('No la sé'));
    await t.pump();
    await t.pump();
    expect(repo.skips, 1);
    expect(find.text('car'), findsOneWidget);
    expect(find.text('Siguiente'), findsOneWidget);
  });

  testWidgets('while it checks, the app loader (not the generic wheel)', (t) async {
    final (audio, repo) = await pump(t);
    repo.hold = Completer();
    await t.tap(find.text('Empezar'));
    await start(t);
    audio.rec!.complete(Recording(wav([(1200, 0), (400, .3), (900, 0)]), true, 2500));
    await t.pump();
    await t.pump();
    expect(find.byKey(const ValueKey('w2w-loader')), findsOneWidget);
    expect(find.byType(CircularProgressIndicator), findsNothing);
    repo.hold!.complete();
    await t.pump();
    await t.pump();
    expect(find.byKey(const ValueKey('w2w-loader')), findsNothing);
    await t.pumpWidget(const SizedBox());
    await t.pump(const Duration(seconds: 2));
  });

  testWidgets('the mic waits for the photo; if it cannot be loaded, the emoji', (t) async {
    final load = Completer<bool>();
    final (audio, _) = await pump(t, photos: (_) => load.future);
    await t.tap(find.text('Empezar'));
    await t.pump(const Duration(seconds: 2));
    expect(audio.rec, isNull);   // still downloading: the mic is closed and no time runs
    load.complete(false);
    await t.pump();
    await start(t);
    expect(audio.rec, isNotNull);
    expect(find.text('🚗'), findsOneWidget);
    await t.pumpWidget(const SizedBox());
  });

  testWidgets('with its photo ready, the photo and not the emoji', (t) async {
    final (audio, _) = await pump(t, photos: (_) async => true);
    await t.tap(find.text('Empezar'));
    await t.pump();
    await start(t);
    expect(audio.rec, isNotNull);
    expect(find.byType(Image), findsOneWidget);
    await t.pumpWidget(const SizedBox());
    await t.pump(const Duration(seconds: 1));
  });

  testWidgets('«No la sé» after saying the word: the word counts', (t) async {
    final (audio, repo) = await pump(t);
    audio.onStop = Recording(wav([(1500, 0), (400, .3), (900, 0)]), true, 2800);
    await t.tap(find.text('Empezar'));
    await start(t);
    await t.pump(LookController.skipAfter);
    await t.tap(find.text('No la sé'));
    await t.pump();
    await t.pump();
    expect(repo.skips, 0);
    expect(repo.times, hasLength(1));
    await t.pumpWidget(const SizedBox());
    await t.pump(const Duration(seconds: 2));
  });

  testWidgets('a sentence with «is» missing: it shows what, and it is said again without counting the time', (t) async {
    final (audio, repo) = await pump(t, kind: LookKind.sentences);
    expect(find.text('¿Qué está pasando?'), findsOneWidget);
    repo.result = LookResult.almost;
    await t.tap(find.text('Empezar'));
    await start(t);
    audio.rec!.complete(Recording(wav([(2000, 0), (900, .3), (1200, 0)]), true, 4100));
    await t.pump();
    await t.pump();
    expect(find.text('Casi. Te faltó «is».'), findsOneWidget);
    expect(find.text('The dog is running.', findRichText: true), findsOneWidget);
    await shot(t, '6-almost');
    await t.pump(const Duration(seconds: 4));
    expect(find.text('1/2'), findsOneWidget);   // it does not go on by itself

    repo.result = LookResult.right;
    await t.tap(find.text('Decirla completa'));
    await start(t);
    expect(find.text('The dog is running.', findRichText: true), findsOneWidget);   // now you can read it
    audio.rec!.complete(Recording(wav([(1500, 0), (900, .3), (1200, 0)]), true, 3600));
    await t.pump();
    await t.pump();
    expect(repo.times.map((x) => x.reactionMs == null), [false, true]);
    expect(find.text('Esta vez no pude medir el tiempo.'), findsNothing);
    await t.pump(const Duration(milliseconds: 1300));
    await start(t);
    expect(find.text('2/2'), findsOneWidget);
    repo.result = LookResult.almost;
    audio.rec!.complete(Recording(wav([(1500, 0), (900, .3), (1200, 0)]), true, 3600));
    await t.pump();
    await t.pump();
    await t.tap(find.text('Seguir'));
    await t.pump();
    expect(find.text('Listo'), findsOneWidget);
    expect(find.text('1/2'), findsOneWidget);   // the second one stayed «almost»: it is not a hit
    expect(find.text('fallada'), findsOneWidget);
  });

  testWidgets('leaving in the middle closes the mic without errors', (t) async {
    final (audio, repo) = await pump(t);
    await t.tap(find.text('Empezar'));
    await start(t);
    await t.pumpWidget(const SizedBox());
    await t.pump(const Duration(seconds: 1));
    expect(audio.rec!.isCompleted, isTrue);
    expect(repo.times, isEmpty);
  });
}
