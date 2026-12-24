// The answers of the server here follow docs/contrato-camino.md and what branch journey-server sends.
import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:ui' as ui;

import 'package:dio/dio.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:material_ui/material_ui.dart';
import 'package:path_provider_platform_interface/path_provider_platform_interface.dart';
import 'package:word_to_word/app.dart';
import 'package:word_to_word/core/network/api_client.dart';
import 'package:word_to_word/core/network/retry_policy.dart';
import 'package:word_to_word/core/services/audio_service.dart';
import 'package:word_to_word/features/auth/data/user_profile.dart';
import 'package:word_to_word/features/auth/presentation/auth_controller.dart';
import 'package:word_to_word/features/journey/data/models/journey_dto.dart';
import 'package:word_to_word/features/journey/domain/entities/journey.dart';
import 'package:word_to_word/features/journey/domain/repositories/journey_repository.dart';
import 'package:word_to_word/features/journey/presentation/providers/journey_providers.dart';
import 'package:word_to_word/features/look/domain/entities/look.dart';
import 'package:word_to_word/features/look/domain/repositories/look_repository.dart';
import 'package:word_to_word/features/look/presentation/providers/look_providers.dart';
import 'package:word_to_word/features/look/presentation/providers/photo_loader.dart';
import 'package:word_to_word/features/pet/data/pet.dart';
import 'package:word_to_word/features/pet/data/pet_repository.dart';
import 'package:word_to_word/features/pet/presentation/brainy_talk_controller.dart';
import 'package:word_to_word/features/pet/presentation/pet_providers.dart';
import 'package:word_to_word/features/practice/data/practice_repository.dart';
import 'package:word_to_word/features/session/data/word_card.dart';

import '../../../support/test_fonts.dart';
import '../../look/domain/find_speech_test.dart' show wav;

const _titles = [
  'Sonidos y primeras palabras', 'Decir qué es y cómo está', 'Contar qué está pasando', 'Tu día a día', 'Hacer preguntas',
  'Contar lo que pasó', 'Hablar de planes', 'Explicar y opinar', 'Resolver cosas de verdad', 'Conversar sin guion',
];

/// GET /api/journey. [done] = steps done today.
Map<String, dynamic> journeyJson({Set<String> done = const {}, bool mistakes = true, int turns = 0, bool suggestion = false, bool unlocked = false, List<String> needs = const ['Di bien 3 frases más', 'Habla un rato con Brainy'], int stage = 3, String practice = 'sentences', bool resting = false, String action = 'sentences', (int, int) failed = (0, 3)}) {
  final steps = [
    {'id': 'images', 'title': 'Imágenes', 'minutes': 2, 'done': done.contains('images')},
    {'id': 'sentences', 'title': 'Frases', 'minutes': 3, 'done': done.contains('sentences')},
    {'id': 'talk', 'title': 'Úsalo con Brainy', 'minutes': 4, 'done': resting || done.contains('talk'), 'topic': 'Qué está pasando a tu alrededor', 'goal_turns': 2, 'turns': turns, if (resting) 'empty': true, if (resting) 'unavailable': true},
    if (mistakes) {'id': 'mistakes', 'title': 'Lo que fallaste', 'minutes': 1, 'done': done.contains('mistakes'), 'count': 3, 'words': failed.$1, 'sentences': failed.$2} else {'id': 'mistakes', 'title': 'Lo que fallaste', 'minutes': 1, 'done': true, 'empty': true},
  ];
  return {
    'stage': {
      'number': stage, 'from': (stage - 1) * 10, 'to': stage * 10, 'level': 'A1', 'title': _titles[stage - 1], 'example': 'The dog is running.', 'percent': (stage - 1) * 10 + 4, 'practice': practice,
      'test': {'unlocked': unlocked, 'needs': needs},
    },
    'stages': [
      for (var n = 1; n <= 10; n++)
        {'number': n, 'to': n * 10, 'level': n <= 4 ? 'A1' : (n <= 7 ? 'A2' : 'B1'), 'title': _titles[n - 1], 'example': '…', 'state': n < stage ? 'done' : (n == stage ? 'current' : 'locked'), 'ready': n <= 4},
    ],
    'today': {'done': steps.every((s) => s['done'] == true), 'steps': steps},
    'suggestion': suggestion ? {'id': 'missing-is', 'text': 'Repite las frases con «is».', 'why': 'Te faltó en 4 de tus últimas 10 frases.', 'action': action, 'accepted': false} : null,
  };
}

Journey journeyOf(Map<String, dynamic> json) => JourneyDto.tryParse(json)!;

/// [now] null = 404. [error] = it cannot be asked.
class FakeJourneyRepo implements JourneyRepository {
  FakeJourneyRepo({this.kept, this.now, this.error});
  JourneyAnswer? kept;
  Journey? now;
  Object? error;
  Completer<void>? hold;
  int fetches = 0;
  final answers = <(String, bool)>[];
  Object? suggestionError;
  StageTestResult? verdict;
  Object? finishError;
  int tests = 0, finishes = 0;

  @override
  Future<JourneyAnswer?> saved() async => kept;
  @override
  Future<JourneyAnswer> fetch() async {
    fetches++;
    if (hold != null) await hold!.future;
    if (error != null) throw error!;
    return JourneyAnswer(now);
  }

  @override
  Future<Journey> answerSuggestion(String id, {required bool accept}) async {
    if (suggestionError != null) throw suggestionError!;
    answers.add((id, accept));
    return now!;
  }

  @override
  Future<StageTest> startTest() async => StageTest(id: 't${++tests}', round: roundOf(LookKind.sentences, testId: 't$tests'));
  @override
  Future<StageTestResult> finishTest(String id) async {
    finishes++;
    if (finishError != null) throw finishError!;
    return verdict!;
  }
}

LookRound roundOf(LookKind kind, {String? testId, int n = 2}) => LookRound(kind: kind, testId: testId, words: [
      for (final (i, (en, es, e)) in (kind == LookKind.words
              ? [('car', 'coche', '🚗'), ('train', 'tren', '🚆')]
              : [('The dog is running.', 'El perro está corriendo.', '🐕'), ('He is walking.', 'Él está caminando.', '🚶')])
          .take(n)
          .indexed)
        LookWord(id: i + 1, key: kind == LookKind.words ? '' : 's$i', word: en, translation: es, picture: e),
    ]);

class FakeLook implements LookRepository {
  FakeLook(this.kind, {this.empty = false});
  final LookKind kind;
  bool empty;
  LookRound? fixed;
  Object? error;
  LookResult result = LookResult.right;
  Object? answerError;
  int rounds = 0;
  final answered = <String>[], skipped = <String>[];

  @override
  Future<LookRound> round() async {
    rounds++;
    if (error != null) throw error!;
    return fixed ?? (empty ? LookRound(kind: kind, words: const []) : roundOf(kind));
  }

  @override
  Future<LookVerdict> answer(LookWord word, Uint8List wav, LookTiming timing) async {
    if (answerError != null) throw answerError!;
    answered.add(word.word);
    return LookVerdict(result: result, missing: result == LookResult.almost ? 'is' : null, heard: 'table', feedback: 'La respuesta es «${word.word}».');
  }

  @override
  Future<LookVerdict> skip(LookWord word) async {
    skipped.add(word.word);
    return const LookVerdict(result: LookResult.skipped);
  }
}

class FakeAudio extends AppAudio {
  FakeAudio() : super(Api());
  Completer<Recording>? rec;
  final said = <String>[];
  int stopped = 0, voiceStopped = 0;
  @override
  Future<void> say(String text, {String lang = 'en', bool slow = false}) async => said.add(text);
  @override
  Future<void> stopVoice() async => voiceStopped++;
  @override
  void stopRecording() {
    stopped++;
    if (rec != null && !rec!.isCompleted) rec!.complete(Recording(Uint8List(0), false, 0));
  }

  @override
  Future<Recording> record({int maxMs = 6000, int silenceMs = 1200, void Function()? onVoice, void Function()? onReady, int quietMs = 0}) {
    rec = Completer();
    onReady?.call();
    return rec!.future;
  }

  @override
  Future<String?> headphones() async => null;
}

class FakeVoice implements BrainyVoice {
  Completer<({Uint8List wav, bool heard})>? hold;
  int stopped = 0;
  @override
  Future<({Uint8List wav, bool heard})> record() async => hold != null ? hold!.future : (wav: Uint8List(10), heard: true);
  @override
  void stopRecording() {
    stopped++;
    if (hold != null && !hold!.isCompleted) hold!.complete((wav: Uint8List(0), heard: false));
  }

  @override
  Future<void> say(String text) async {}
}

class FakeTalk implements BrainyTalkApi {
  /// What the server does with each answer.
  void Function(int)? onTurn;
  int finished = 0;
  final sent = <List<Map<String, String>>>[];
  @override
  Future<int> start() async => 7;
  @override
  Future<String> transcribe(int sessionId, Uint8List wav) async => 'My mother is cooking';
  @override
  Future<BrainyTurn> talk(List<Map<String, String>> messages, int sessionId) async {
    sent.add(messages);
    onTurn?.call(sent.length);
    return BrainyTurn(reply: 'Yum! And your brother?', left: 20 - sent.length);
  }

  @override
  Future<void> finish(int sessionId) async => finished++;
}

PetState petState({int left = 20, bool talk = true}) => PetState.tryParse({
      'name': 'Pipo', 'named': true, 'welcomed': true, 'points': 45,
      'stage': {'index': 1, 'key': 'sprout', 'count': 5, 'from': 15, 'next': 60, 'progress': 0.5},
      'regions': {
        'words': {'count': 15, 'target': 300, 'level': 0.05}, 'memory': {'count': 5, 'target': 150, 'level': 0.03},
        'path': {'count': 2, 'target': 12, 'level': 0.16}, 'habit': {'count': 4, 'target': 30, 'level': 0.13}, 'links': {'level': 0.09},
      },
      if (talk) 'talk': {'opener': "Hi! It's Pipo.", 'left': left, 'limit': 20},
    })!;

class FakePractice implements PracticeRepository {
  FakePractice([this.mistakes = const []]);
  List<Mistake> mistakes;
  @override
  Future<PracticeData> fetch() async => PracticeData(mistakes: mistakes, cards: const []);
}

class SignedIn extends AuthController {
  SignedIn([this.id = 86]);
  final int id;
  static Map<String, dynamic> me(int id) => {...jsonDecode(File('test/fixtures/me.json').readAsStringSync()) as Map<String, dynamic>, 'id': id, 'name': 'Reynaldo'};
  @override
  Future<UserProfile?> build() async => UserProfile.fromJson(me(id));
  void become(int? id) => state = AsyncData(id == null ? null : UserProfile.fromJson(me(id)));
}

/// Everything but the path answers like the demo student.
class _Fixtures implements HttpClientAdapter {
  @override
  Future<ResponseBody> fetch(RequestOptions o, Stream<Uint8List>? body, Future<void>? cancel) async {
    final f = File('test/fixtures/${o.uri.path.replaceFirst(RegExp(r'^.*?/api/'), '').replaceAll('/', '_')}.json');
    return ResponseBody.fromString(f.existsSync() ? f.readAsStringSync() : '{}', 200, headers: {Headers.contentTypeHeader: ['application/json']});
  }

  @override
  void close({bool force = false}) {}
}

class TempPaths extends PathProviderPlatform {
  TempPaths(this.dir);
  final String dir;
  @override
  Future<String?> getApplicationSupportPath() async => dir;
  @override
  Future<String?> getApplicationDocumentsPath() async => dir;
  @override
  Future<String?> getTemporaryPath() async => dir;
  @override
  Future<String?> getApplicationCachePath() async => dir;
}

/// setUpAll of the tests that open the real app.
Future<void> prepareApp() async {
  for (final ch in [
    'com.ryanheise.just_audio.methods', 'com.llfbandit.record/messages', 'com.ryanheise.audio_session', 'plugins.it_nomads.com/flutter_secure_storage',
    'dexterous.com/flutter/local_notifications', 'flutter_timezone', 'w2w/airpods', 'de.ffuf.in_app_update/methods',
  ]) {
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(MethodChannel(ch), (_) async => null);
  }
  PathProviderPlatform.instance = TempPaths(Directory.systemTemp.createTempSync('w2w-journey').path);
  await useTestFonts();
  GoogleFonts.config.allowRuntimeFetching = false;
}

/// The real app (router, tabs, screens) with a fake path, microphone and Brainy.
class JourneyApp {
  JourneyApp(this.t, {FakeJourneyRepo? repo, PetState? pet, this.noPet = false, List<Mistake> spoken = const []})
      : repo = repo ?? FakeJourneyRepo(now: journeyOf(journeyJson())),
        pet = pet ?? petState(),
        practice = FakePractice(spoken);
  final WidgetTester t;
  final FakeJourneyRepo repo;
  final PetState pet;
  final bool noPet;
  final FakePractice practice;
  final audio = FakeAudio(), voice = FakeVoice(), talk = FakeTalk(), auth = SignedIn();
  final words = FakeLook(LookKind.words), sentences = FakeLook(LookKind.sentences);
  final failedWords = FakeLook(LookKind.words, empty: true), failedSentences = FakeLook(LookKind.sentences), test = FakeLook(LookKind.sentences);
  final _key = GlobalKey();

  Future<void> open({Size size = const Size(390, 844), double textScale = 1, bool wait = true}) async {
    t.view.physicalSize = size * 2;
    t.view.devicePixelRatio = 2;
    t.platformDispatcher.textScaleFactorTestValue = textScale;
    addTearDown(t.view.reset);
    addTearDown(t.platformDispatcher.clearTextScaleFactorTestValue);
    LookRepository look(LookKind k, FakeLook a, FakeLook b) => k == LookKind.words ? a : b;
    await t.pumpWidget(ProviderScope(
      retry: appRetry,
      overrides: [
        apiProvider.overrideWithValue(Api(dio: Dio(BaseOptions(baseUrl: 'https://test/api'))..httpClientAdapter = _Fixtures())),
        authControllerProvider.overrideWith(() => auth),
        audioProvider.overrideWithValue(audio),
        headphonesProvider.overrideWith((ref) => Stream.value(null)),
        journeyRepositoryProvider.overrideWithValue(repo),
        lookRepositoryProvider.overrideWith((ref, k) => look(k, words, sentences)),
        lookMistakesRepositoryProvider.overrideWith((ref, k) => look(k, failedWords, failedSentences)),
        lookTestRepositoryProvider.overrideWith((ref, _) => test),
        photoLoaderProvider.overrideWithValue((_) async => false),
        petProvider.overrideWith((ref) async => noPet ? null : pet),
        brainyTalkApiProvider.overrideWithValue(talk),
        brainyVoiceProvider.overrideWithValue(voice),
        practiceRepositoryProvider.overrideWithValue(practice),
      ],
      child: RepaintBoundary(key: _key, child: const WordToWordApp()),
    ));
    if (wait) await settle(12);
  }

  Future<void> settle([int times = 6]) async {
    for (var i = 0; i < times; i++) {
      await t.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 20)));
      await t.pump(const Duration(milliseconds: 120));
    }
  }

  Future<void> tap(Finder f) async {
    await t.ensureVisible(f);
    await t.pump();
    await t.tap(f);
    await settle();
  }

  Future<void> tab(String name) => tap(find.descendant(of: find.byType(NavigationBar), matching: find.text(name)));

  /// Answers the picture on screen out loud, and lets it go on by itself when it was right.
  Future<void> answer({bool first = false}) async {
    if (first) {
      await t.tap(find.text('Empezar'));
      await t.pump();
    }
    await t.pump(const Duration(milliseconds: 500));
    await t.pump();
    audio.rec!.complete(Recording(wav([(1500, 0), (500, .3), (900, 0)]), true, 2900));
    await t.pump();
    await t.pump();
  }

  /// A whole round of two, all right.
  Future<void> playRound() async {
    await answer(first: true);
    await t.pump(const Duration(milliseconds: 1300));
    await t.pump();
    await answer();
    await t.pump(const Duration(milliseconds: 1300));
    await t.pump();
    await t.pump();
  }

  /// Closes everything so that no timer is left.
  Future<void> close() async {
    await t.pumpWidget(const SizedBox());
    await t.pump(const Duration(seconds: 10));
  }

  /// PNG to look at: flutter test --dart-define=JOURNEY_SHOTS=/folder
  Future<void> shot(String name) async {
    const dir = String.fromEnvironment('JOURNEY_SHOTS');
    if (dir.isEmpty) return;
    await t.pump(const Duration(milliseconds: 400));
    await t.runAsync(() async {
      final img = await (_key.currentContext!.findRenderObject()! as RenderRepaintBoundary).toImage(pixelRatio: 2);
      File('$dir/$name.png')
        ..createSync(recursive: true)
        ..writeAsBytesSync((await img.toByteData(format: ui.ImageByteFormat.png))!.buffer.asUint8List());
    });
  }
}
