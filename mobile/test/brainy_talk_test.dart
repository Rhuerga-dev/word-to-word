// "Talk with Brainy": the chat controller and the one Brainy block (mic, bubble, chat, hearts, exercises link).
import 'dart:async';
import 'dart:typed_data';

import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:word_to_word/core/network/api_client.dart';
import 'package:word_to_word/core/theme/app_theme.dart';
import 'package:word_to_word/core/widgets/w2w_loader.dart';
import 'package:word_to_word/features/pet/data/pet.dart';
import 'package:word_to_word/features/pet/data/pet_repository.dart';
import 'package:word_to_word/features/pet/presentation/brainy_room.dart';
import 'package:word_to_word/features/pet/presentation/brainy_talk_controller.dart';
import 'package:word_to_word/features/pet/presentation/pet_care_panel.dart';
import 'package:word_to_word/features/pet/presentation/pet_providers.dart';

Map<String, dynamic> _pet({String mood = 'hungry', int left = 20, bool talk = true, int joy = 2}) => {
      'name': 'Pipo',
      'points': 45,
      'stage': {'index': 1, 'key': 'sprout', 'count': 5, 'from': 15, 'next': 60, 'progress': 0.5},
      'regions': {
        'words': {'count': 15, 'target': 300, 'level': 0.05},
        'memory': {'count': 5, 'target': 150, 'level': 0.03},
        'path': {'count': 2, 'target': 12, 'level': 0.16},
        'habit': {'count': 4, 'target': 30, 'level': 0.13},
        'links': {'level': 0.09},
      },
      'care': {
        'needs': {
          'food': {'hearts': 1, 'max': 4},
          'joy': {'hearts': joy, 'max': 4},
          'clean': {'hearts': 4, 'max': 4},
          'health': {'hearts': 4, 'max': 4},
        },
        'mood': mood,
        'history': [],
      },
      if (talk) 'talk': {'opener': "Hi! It's Pipo. I'm a little hungry for new words. What did you do today?", 'left': left, 'limit': 20},
    };

class _FakeVoice implements BrainyVoice {
  bool heard = true;
  final said = <String>[];
  bool stopped = false;

  @override
  Future<({Uint8List wav, bool heard})> record() async => (wav: Uint8List(10), heard: heard);
  @override
  void stopRecording() => stopped = true;
  @override
  Future<void> say(String text) async => said.add(text);
}

class _FakeApi implements BrainyTalkApi {
  String heard = 'I cook yesterday';
  int starts = 0, finished = 0;
  final sent = <List<Map<String, String>>>[];
  Object? error;
  Completer<void>? hold;

  @override
  Future<int> start() async => ++starts;
  @override
  Future<String> transcribe(int sessionId, Uint8List wav) async => heard;
  @override
  Future<BrainyTurn> talk(List<Map<String, String>> messages, int sessionId) async {
    sent.add(messages);
    if (hold != null) await hold!.future;
    if (error != null) throw error!;
    return BrainyTurn(
      reply: 'Yum! What did you cook?',
      feedback: 'Bien dicho.',
      fixes: const [('I cook yesterday', 'I cooked yesterday')],
      left: 19,
      pet: PetState.tryParse(_pet(joy: 3)),
    );
  }

  @override
  Future<void> finish(int sessionId) async => finished++;
}

void main() {
  final pet = PetState.tryParse(_pet())!;

  test('the pet brings the chat info; an older server has none', () {
    expect(pet.talk!.opener, contains('Pipo'));
    expect(pet.talk!.left, 20);
    expect(PetState.tryParse(_pet(talk: false))!.talk, isNull);
  });

  group('controller', () {
    late _FakeApi api;
    late _FakeVoice voice;
    late ProviderContainer c;

    setUp(() {
      api = _FakeApi();
      voice = _FakeVoice();
      c = ProviderContainer(overrides: [
        brainyTalkApiProvider.overrideWithValue(api),
        brainyVoiceProvider.overrideWithValue(voice),
        petProvider.overrideWith((ref) async => pet),
      ]);
      addTearDown(c.dispose);
    });

    test('a turn: record → text → Brainy answers, speaks, and the correction goes under my line', () async {
      final sub = c.listen(brainyTalkProvider, (_, _) {});
      addTearDown(sub.close);
      await c.read(brainyTalkProvider.notifier).tap(pet);
      final s = c.read(brainyTalkProvider);

      expect(s.phase, BrainyPhase.idle);
      expect(s.messages.map((m) => m.text), ['I cook yesterday', 'Yum! What did you cook?']);
      expect(s.messages.first.fixes.single.$2, 'I cooked yesterday');
      expect(s.messages.first.feedback, 'Bien dicho.');
      expect(s.lastReply, 'Yum! What did you cook?');
      expect(s.left, 19);
      expect(voice.said, ['Yum! What did you cook?']);
      // The opening line goes first and the last message is always the student's.
      expect(api.sent.single.first, {'role': 'assistant', 'content': pet.talk!.opener});
      expect(api.sent.single.last, {'role': 'user', 'content': 'I cook yesterday'});
      expect(api.starts, 1);
    });

    test('silence does not call Brainy', () async {
      final sub = c.listen(brainyTalkProvider, (_, _) {});
      addTearDown(sub.close);
      voice.heard = false;
      await c.read(brainyTalkProvider.notifier).tap(pet);
      expect(api.sent, isEmpty);
      expect(c.read(brainyTalkProvider).status, contains('No te oí'));
    });

    test('429: Brainy is tired, the line is taken back and the mic is off', () async {
      final sub = c.listen(brainyTalkProvider, (_, _) {});
      addTearDown(sub.close);
      api.error = ApiException('Brainy está cansado, vuelve mañana.', 429);
      await c.read(brainyTalkProvider.notifier).tap(pet);
      final s = c.read(brainyTalkProvider);
      expect(s.messages, isEmpty);
      expect(s.left, 0);
      expect(s.status, 'Brainy está cansado, vuelve mañana.');

      api.error = null;
      await c.read(brainyTalkProvider.notifier).tap(pet);   // no more turns today
      expect(api.sent, hasLength(1));
    });

    test('the history sent is capped at 20 messages', () async {
      final sub = c.listen(brainyTalkProvider, (_, _) {});
      addTearDown(sub.close);
      for (var i = 0; i < 12; i++) {
        await c.read(brainyTalkProvider.notifier).send('line $i', pet.talk!.opener);
      }
      expect(api.sent.last, hasLength(BrainyTalkController.maxHistory));
      expect(api.sent.last.last, {'role': 'user', 'content': 'line 11'});
    });

    test('leaving closes the speaking session', () async {
      final sub = c.listen(brainyTalkProvider, (_, _) {});
      await c.read(brainyTalkProvider.notifier).tap(pet);
      sub.close();
      await Future<void>.delayed(Duration.zero);
      expect(api.finished, 1);
    });
  });

  group('screen', () {
    Future<(_FakeApi, _FakeVoice)> pump(WidgetTester tester, PetState p) async {
      tester.view.physicalSize = const Size(1080, 4800);
      tester.view.devicePixelRatio = 2.625;
      addTearDown(tester.view.reset);
      final api = _FakeApi(), voice = _FakeVoice();
      await tester.pumpWidget(ProviderScope(
        overrides: [
          brainyTalkApiProvider.overrideWithValue(api),
          brainyVoiceProvider.overrideWithValue(voice),
          petProvider.overrideWith((ref) async => p),
        ],
        child: MaterialApp(theme: W.theme(), home: Scaffold(body: SingleChildScrollView(child: BrainyRoom(pet: p, onExercises: (_) async {})))),
      ));
      await tester.pump();
      return (api, voice);
    }

    testWidgets('Brainy opens with its line, then the mic; one hearts panel and one exercises link', (tester) async {
      await pump(tester, pet);
      expect(find.textContaining("Hi! It's Pipo"), findsOneWidget);
      expect(find.byKey(const ValueKey('brainy-mic')), findsOneWidget);
      expect(find.text('Toca el micro y háblale en inglés.'), findsOneWidget);
      expect(find.byType(PetNeedsCard), findsOneWidget);
      expect(find.text('Ejercicios para Brainy'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    testWidgets('while Brainy thinks there is a loader in its bubble; then its reply and my corrected line', (tester) async {
      final (api, _) = await pump(tester, pet);
      api.hold = Completer<void>();
      await tester.tap(find.byKey(const ValueKey('brainy-mic')));
      await tester.pump();
      await tester.pump();
      expect(find.descendant(of: find.byKey(const ValueKey('brainy-says')), matching: find.byType(W2WLoader)), findsOneWidget);
      expect(find.text('Brainy está pensando…'), findsOneWidget);

      api.hold!.complete();
      await tester.pump();
      await tester.pump();
      expect(find.descendant(of: find.byKey(const ValueKey('brainy-says')), matching: find.text('Yum! What did you cook?')), findsOneWidget);
      expect(find.text('I cook yesterday'), findsOneWidget);
      expect(find.text('Bien dicho.'), findsOneWidget);
      await tester.pump(const Duration(seconds: 2));
      expect(tester.takeException(), isNull);
    });

    testWidgets('no turns left: Brainy is tired and the mic does nothing', (tester) async {
      final (api, _) = await pump(tester, PetState.tryParse(_pet(left: 0))!);
      expect(find.text('Brainy está cansado, vuelve mañana.'), findsOneWidget);
      await tester.tap(find.byKey(const ValueKey('brainy-mic')), warnIfMissed: false);
      await tester.pump();
      expect(api.starts, 0);
    });

    testWidgets('an older server (no chat): its usual bubble and no mic', (tester) async {
      await pump(tester, PetState.tryParse(_pet(talk: false))!);
      expect(find.byKey(const ValueKey('brainy-mic')), findsNothing);
      expect(find.text("I'm hungry!"), findsOneWidget);
      expect(find.byType(PetNeedsCard), findsOneWidget);
    });
  });
}
