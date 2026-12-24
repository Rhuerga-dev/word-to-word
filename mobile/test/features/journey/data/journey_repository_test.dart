import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:word_to_word/core/network/api_client.dart';
import 'package:word_to_word/core/storage/offline_cache.dart';
import 'package:word_to_word/features/auth/presentation/auth_controller.dart';
import 'package:word_to_word/features/journey/data/repositories/journey_repository_impl.dart';
import 'package:word_to_word/features/journey/data/sources/journey_local_source.dart';
import 'package:word_to_word/features/journey/data/sources/journey_remote_source.dart';
import 'package:word_to_word/features/journey/domain/entities/journey.dart';
import 'package:word_to_word/features/journey/presentation/providers/journey_providers.dart';
import 'package:word_to_word/features/look/data/models/look_dto.dart';
import 'package:word_to_word/features/look/data/repositories/look_repository_impl.dart';
import 'package:word_to_word/features/look/data/sources/look_remote_source.dart';
import 'package:word_to_word/features/look/domain/entities/look.dart';

import '../support/journey_fakes.dart';

/// The server: [journey] null = 404; [status] forces an error; [down] = no internet.
class _Server implements HttpClientAdapter {
  Map<String, dynamic>? journey = journeyJson();
  int status = 200, me = 1;
  bool down = false;
  Completer<void>? holdJourney;
  final asked = <(String, Object?)>[];

  @override
  Future<ResponseBody> fetch(RequestOptions o, Stream<Uint8List>? body, Future<void>? cancel) async {
    final path = '${o.uri.path.replaceFirst('/api', '')}${o.uri.hasQuery ? '?${o.uri.query}' : ''}';
    asked.add(('${o.method} $path', o.data is FormData ? Map.fromEntries((o.data as FormData).fields) : o.data));
    ResponseBody json(Object? data, [int code = 200]) => ResponseBody.fromString(jsonEncode(data), code, headers: {Headers.contentTypeHeader: ['application/json']});
    if (path == '/journey') {
      final answer = journey, code = status;
      if (holdJourney != null) await holdJourney!.future;
      if (!down) return code != 200 ? json({'message': 'x'}, code) : (answer == null ? json({'message': 'Not Found'}, 404) : json(answer));
    }
    if (down) throw DioException.connectionError(requestOptions: o, reason: 'no internet');
    return switch (path) {
      '/me' => json(SignedIn.me(me)),
      '/auth/login' => json({'token': 'tok-$me'}),
      '/journey/suggestion' => json(journey),
      '/journey/test' => json({
          'id': 'abc', 'kind': 'sentences', 'pass': {'right': 8, 'reaction_ms': 2000},
          'sentences': [{'key': 'he-is-walking', 'text': 'He is walking.', 'translation': 'Él está caminando.', 'clip': 'https://x.test/c.webp', 'hint': 'Él'}],
        }),
      '/journey/test/abc/finish' => json({'passed': true, 'right': 9, 'total': 10, 'avg_reaction_ms': 1500, 'message': 'Muy bien.', 'stage': journeyJson(stage: 4)['stage']}),
      _ => json({'result': 'right', 'sentences': <Object>[], 'words': <Object>[]}),
    };
  }

  @override
  void close({bool force = false}) {}
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late _Server server;
  late Api api;
  late Directory dir;
  late DateTime now;
  final boxes = <ProviderContainer>[];

  setUp(() {
    server = _Server();
    api = Api(baseUrl: 'https://test/api')..dio.httpClientAdapter = server;
    dir = Directory.systemTemp.createTempSync('w2w-journey-data');
    now = DateTime(2026, 12, 23, 10);
    FlutterSecureStorage.setMockInitialValues({});
  });
  tearDown(() async {
    for (final b in boxes) {
      b.dispose();
    }
    boxes.clear();
    await Future<void>.delayed(const Duration(milliseconds: 20));
    dir.deleteSync(recursive: true);
  });

  JourneyRepositoryImpl repo([int account = 1]) => JourneyRepositoryImpl(JourneyRemoteSource(api), JourneyLocalSource(OfflineCache(api, dir: () async => dir), account), now: () => now);
  Future<void> written() => Future<void>.delayed(const Duration(milliseconds: 30));

  test('the contract, field by field', () async {
    server.journey = journeyJson(done: {'images'}, turns: 1, suggestion: true, unlocked: true, needs: const ['Habla un rato con Brainy'], failed: (1, 2));
    final j = (await repo().fetch()).journey!;
    expect([j.stage.number, j.stage.percent, j.stage.practice, j.stage.test.needsChat, j.stage.test.ready, j.stage.test.needs], [3, 24, LookKind.sentences, true, false, ['Habla un rato con Brainy']]);
    expect([for (final s in j.stages) s.state].take(4), [StageState.done, StageState.done, StageState.current, StageState.locked]);
    expect((j.stages[3].ready, j.stages[4].ready), (true, false));
    expect([for (final s in j.steps) (s.id, s.done, s.minutes)], [(StepId.images, true, 2), (StepId.sentences, false, 3), (StepId.talk, false, 4), (StepId.mistakes, false, 1)]);
    expect((j.steps[2].goalTurns, j.steps[2].turns, j.steps[2].topic, j.steps[3].count, j.steps[3].words, j.steps[3].sentences), (2, 1, 'Qué está pasando a tu alrededor', 3, 1, 2));
    expect((j.suggestion!.id, j.suggestion!.action, j.openSuggestion != null), ('missing-is', SuggestionAction.sentences, true));
    server.journey = journeyJson(suggestion: true, action: 'something-new', resting: true);
    final next = (await repo().fetch()).journey!;
    expect((next.suggestion!.action, next.steps[2].unavailable, next.steps[2].pending), (null, true, false));
  });

  test('sentences without a clip: the photo, or the emoji, and the hint', () {
    final r = LookDto.sentences({'sentences': [
      {'key': 'a', 'text': 'This is my car.', 'clip': null, 'picture': '🚗', 'photo': 'https://x.test/car.jpg', 'hint': 'Es tuyo.'},
      {'key': 'b', 'text': 'I am tired.', 'clip': null, 'picture': '🥱', 'photo': null, 'hint': null},
      {'key': 'c', 'text': 'He is walking.', 'clip': 'https://x.test/c.webp', 'picture': null},
    ]});
    expect([for (final w in r.words) (w.picture, w.photo, w.hint)], [('🚗', 'https://x.test/car.jpg', 'Es tuyo.'), ('🥱', null, null), ('🎬', 'https://x.test/c.webp', null)]);
  });

  test('404 = not for this account, and it is remembered; a network or server error is thrown and changes nothing', () async {
    final r = repo();
    expect(await r.saved(), isNull);
    server.journey = null;
    expect((await r.fetch()).enabled, isFalse);
    await written();
    expect((await repo().saved())!.enabled, isFalse);

    server.journey = journeyJson();
    expect((await r.fetch()).enabled, isTrue);
    await written();
    server.status = 500;
    await expectLater(r.fetch(), throwsA(isA<ApiException>()));
    server
      ..status = 200
      ..down = true;
    await expectLater(r.fetch(), throwsA(isA<ApiException>().having((e) => e.isNetwork, 'network', isTrue)));
    server
      ..down = false
      ..journey = {'hello': 1};   // not a journey
    await expectLater(r.fetch(), throwsA(isA<FormatException>()));
    await written();
    expect((await repo().saved())!.journey!.stage.number, 3);
  });

  test('the saved copy: ticks only on the same day, and another account does not see it', () async {
    server.journey = journeyJson(done: {'images'});
    await repo().fetch();
    await written();
    expect((await repo().saved())!.journey!.status, DayStatus.halfway);
    now = DateTime(2026, 12, 24, 8);
    expect((await repo().saved())!.journey!.status, DayStatus.fresh);
    expect(await repo(2).saved(), isNull);
    expect(await repo(0).saved(), isNull);
  });

  test('suggestion and test: what is sent and what comes back', () async {
    final r = repo();
    await r.answerSuggestion('missing-is', accept: false);
    expect('${server.asked.last}', '(POST /journey/suggestion, {id: missing-is, accept: false})');
    final t = await r.startTest();
    expect((t.id, t.passRight, t.round.kind, t.round.testId, t.round.words.single.hint), ('abc', 8, LookKind.sentences, 'abc', 'Él'));
    final v = await r.finishTest('abc');
    expect((v.passed, v.right, v.avgReactionMs, v.stage!.number), (true, 9, 1500, 4));
  });

  test('the answers of a test carry its id; the mistakes round asks only for mistakes', () async {
    final remote = LookRemoteSource(api), word = roundOf(LookKind.sentences).words.first;
    final inTest = SentenceRepositoryImpl(remote, testId: 'abc');
    await inTest.answer(word, Uint8List(4), const LookTiming(reactionMs: 900, speakMs: 700));
    expect(server.asked.last.$2, {'reaction_ms': '900', 'speak_ms': '700', 'test': 'abc'});
    await inTest.skip(word);
    expect(server.asked.last.$2, {'skipped': true, 'test': 'abc'});
    await SentenceRepositoryImpl(remote, mistakes: true).round();
    await LookRepositoryImpl(remote, mistakes: true).round();
    await LookRepositoryImpl(remote).round();
    expect([for (final a in server.asked.reversed.take(3)) a.$1], ['GET /look', 'GET /look?mistakes=1', 'GET /sentences?mistakes=1']);
  });

  group('the mode, with the real session', () {
    ProviderContainer app() {
      api = Api(baseUrl: 'https://test/api')..dio.httpClientAdapter = server;
      final c = ProviderContainer(retry: (_, _) => null, overrides: [
        apiProvider.overrideWithValue(api),
        offlineCacheProvider.overrideWith((ref) => OfflineCache(api, dir: () async => dir, onOffline: (v) => ref.read(offlineProvider.notifier).set(v))),
      ]);
      boxes.add(c);
      c.listen(journeyModeProvider, (_, _) {});
      return c;
    }

    Future<bool?> mode(ProviderContainer c) async {
      await c.read(authControllerProvider.future);
      await c.read(journeyProvider.future);
      await written();
      return c.read(journeyModeProvider);
    }

    test('it opens offline signed in and in the last mode; the network never logs out', () async {
      FlutterSecureStorage.setMockInitialValues({'token': 'tok-1'});
      expect(await mode(app()), isTrue);
      server.down = true;
      final c = app();
      expect(await mode(c), isTrue);
      expect(c.read(authControllerProvider).value?.id, 1);
      expect(c.read(journeyProvider).value!.offline, isTrue);
      expect(await const FlutterSecureStorage().read(key: 'token'), 'tok-1');
    });

    test('offline with nothing saved: the usual app, and the token is kept for next time', () async {
      FlutterSecureStorage.setMockInitialValues({'token': 'tok-1'});
      server.down = true;
      final c = app();
      expect(await c.read(authControllerProvider.future), isNull);
      expect(await const FlutterSecureStorage().read(key: 'token'), 'tok-1');
      server.down = false;
      expect(await mode(app()), isTrue);
    });

    test('a 401 is the only thing that logs out, and it forgets the profile', () async {
      FlutterSecureStorage.setMockInitialValues({'token': 'tok-1'});
      expect(await mode(app()), isTrue);
      final c = app();
      await mode(c);
      server.status = 401;
      await c.read(journeyProvider.notifier).refresh();
      await written();
      expect(c.read(authControllerProvider).value, isNull);
      server
        ..status = 200
        ..down = true;
      FlutterSecureStorage.setMockInitialValues({'token': 'tok-1'});
      expect(await app().read(authControllerProvider.future), isNull);
    });

    test('switched off by the server while it is open: 5 tabs; a server error changes nothing', () async {
      FlutterSecureStorage.setMockInitialValues({'token': 'tok-1'});
      final c = app();
      expect(await mode(c), isTrue);
      server.status = 500;
      await c.read(journeyProvider.notifier).refresh();
      expect(c.read(journeyModeProvider), isTrue);
      server
        ..status = 200
        ..journey = null;
      await c.read(journeyProvider.notifier).refresh();
      expect(c.read(journeyModeProvider), isFalse);
    });

    test('another account does not inherit the mode, not even for a moment or from a late answer', () async {
      FlutterSecureStorage.setMockInitialValues({'token': 'tok-1'});
      final c = app(), seen = <bool?>[];
      expect(await mode(c), isTrue);
      final auth = c.read(authControllerProvider.notifier);

      // The first account asks again and the answer is slow…
      final hold = server.holdJourney = Completer<void>();
      unawaited(c.read(journeyProvider.notifier).refresh());
      await Future<void>.delayed(Duration.zero);
      await auth.logout();
      server
        ..holdJourney = null
        ..journey = null
        ..me = 2;
      c.listen(journeyModeProvider, (_, now) => seen.add(now));
      await auth.login('b@example.com', 'x');
      expect(await mode(c), isFalse);
      hold.complete();   // …and arrives when the second one is in
      await written();
      expect(c.read(journeyModeProvider), isFalse);
      expect(seen, isNot(contains(true)));

      // Back to the first one: its mode, at once, without internet.
      await auth.logout();
      server
        ..me = 1
        ..journey = journeyJson();
      await auth.login('a@example.com', 'x');
      expect(await mode(c), isTrue);
    });
  });
}
