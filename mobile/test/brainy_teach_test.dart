// «Enséñale una palabra» (6b): Brainy asks a due word out loud, listens, and the server grades the explanation.
import 'dart:async';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:word_to_word/core/l10n/strings_en.dart';
import 'package:word_to_word/core/network/api_client.dart';
import 'package:word_to_word/core/theme/app_theme.dart';
import 'package:word_to_word/features/pet/data/pet.dart';
import 'package:word_to_word/features/pet/data/pet_repository.dart';
import 'package:word_to_word/features/pet/presentation/brainy_talk_controller.dart';
import 'package:word_to_word/features/pet/presentation/brainy_teach.dart';
import 'package:word_to_word/features/pet/presentation/pet_home.dart';
import 'package:word_to_word/features/pet/presentation/pet_providers.dart';

Map<String, dynamic> _pet({Map<String, dynamic>? teach, Map<String, dynamic>? memory}) => {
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
          'food': {'hearts': 2, 'max': 4},
          'joy': {'hearts': 2, 'max': 4},
          'clean': {'hearts': 3, 'max': 4},
          'health': {'hearts': 4, 'max': 4},
        },
        'mood': 'ok',
        'history': [],
      },
      'talk': {'opener': "Hi! It's Pipo. How is your day going?", 'left': 20, 'limit': 20},
      if (teach != null) 'teach': teach,
      if (memory != null) 'memory': memory,
    };

const _borrow = TeachWord(id: 7, word: 'borrow', question: 'What does "borrow" mean? Can you explain it to me in English?', due: 2);
const _abandon = TeachWord(id: 8, word: 'abandon', question: 'What does "abandon" mean? Can you explain it to me in English?', due: 1);

class _FakeVoice implements BrainyVoice {
  bool heard = true;
  final said = <String>[];
  int stops = 0;

  @override
  Future<({Uint8List wav, bool heard})> record() async => (wav: Uint8List(10), heard: heard);
  @override
  void stopRecording() => stops++;
  @override
  Future<void> say(String text) async => said.add(text);
}

class _FakeApi implements BrainyTeachApi {
  TeachWord? first = _borrow;
  TeachResult result = const TeachResult(heard: 'you take it and give it back', result: 'right', say: 'Oh, I get it! Thank you! Let me try: Can I borrow your pen?', next: _abandon);
  Object? error;
  final answered = <int>[];
  Completer<void>? hold;

  @override
  Future<TeachWord?> next() async => first;
  @override
  Future<TeachResult> answer(int wordId, Uint8List wav) async {
    answered.add(wordId);
    if (hold != null) await hold!.future;
    if (error != null) throw error!;
    return result;
  }
}

void main() {
  test('the pet brings the teach info and what it remembers; an older server has none', () {
    final p = PetState.tryParse(_pet(teach: {'due': 3, 'available': true}, memory: {'facts': ['likes coffee'], 'taught': ['borrow']}))!;
    expect(p.teach!.canAsk, isTrue);
    expect(p.teach!.due, 3);
    expect(p.memory!.facts, ['likes coffee']);
    expect(p.memory!.taught, ['borrow']);
    final old = PetState.tryParse(_pet())!;
    expect(old.teach, isNull);
    expect(old.memory, isNull);
    expect(PetState.tryParse(_pet(teach: {'due': 0, 'available': true}))!.teach!.canAsk, isFalse);
    expect(PetState.tryParse(_pet(teach: {'due': 4, 'available': false}))!.teach!.canAsk, isFalse);
  });

  test('a result is parsed with the easy definition and the next word', () {
    final r = TeachResult.fromJson({
      'heard': 'an animal',
      'result': 'wrong',
      'say': "Hmm… I didn't understand.",
      'word': {'id': 7, 'word': 'borrow', 'definition': 'To take something and give it back.', 'translation': 'pedir prestado'},
      'next': {'id': 8, 'word': 'abandon', 'question': 'What does "abandon" mean?', 'due': 1},
    });
    expect(r.understood, isFalse);
    expect(r.definition, 'To take something and give it back.');
    expect(r.next!.word, 'abandon');
    expect(TeachResult.fromJson({'heard': '', 'silent': true}).silent, isTrue);
  });

  test('new texts have their English version', () {
    for (final key in ['Enséñale una palabra', 'Enséñale una palabra ({0})', 'Olvidar todo', 'Lo que Brainy recuerda de ti', 'Otra palabra']) {
      expect(stringsEn.containsKey(key), isTrue, reason: key);
    }
  });

  group('controller', () {
    late _FakeApi api;
    late _FakeVoice voice;
    late ProviderContainer c;
    final pet = PetState.tryParse(_pet(teach: {'due': 2, 'available': true}))!;

    setUp(() {
      api = _FakeApi();
      voice = _FakeVoice();
      c = ProviderContainer(overrides: [
        brainyTeachApiProvider.overrideWithValue(api),
        brainyVoiceProvider.overrideWithValue(voice),
        petProvider.overrideWith((ref) async => pet),
      ]);
      addTearDown(c.dispose);
    });

    test('hands-free: Brainy asks out loud, listens by itself, and answers with the word', () async {
      final sub = c.listen(brainyTeachProvider, (_, __) {});
      addTearDown(sub.close);
      await c.read(brainyTeachProvider.notifier).start();
      final s = c.read(brainyTeachProvider);

      expect(voice.said.first, _borrow.question);
      expect(api.answered, [7]);
      expect(s.phase, TeachPhase.answered);
      expect(s.result!.understood, isTrue);
      expect(s.taught, 1);
      expect(voice.said.last, contains('Can I borrow your pen?'));

      // «Otra palabra» goes on with the next due word the server sent.
      await c.read(brainyTeachProvider.notifier).nextWord();
      expect(voice.said, contains(_abandon.question));
      expect(api.answered, [7, 8]);
    });

    test('silence never counts: it waits for the mic', () async {
      voice.heard = false;
      final sub = c.listen(brainyTeachProvider, (_, __) {});
      addTearDown(sub.close);
      await c.read(brainyTeachProvider.notifier).start();
      final s = c.read(brainyTeachProvider);
      expect(api.answered, isEmpty);
      expect(s.phase, TeachPhase.idle);
      expect(s.status, contains('No te oí'));

      voice.heard = true;
      await c.read(brainyTeachProvider.notifier).tapMic();
      expect(api.answered, [7]);
    });

    test('nothing due: Brainy says thanks and there is no mic', () async {
      api.first = null;
      final sub = c.listen(brainyTeachProvider, (_, __) {});
      addTearDown(sub.close);
      await c.read(brainyTeachProvider.notifier).start();
      expect(c.read(brainyTeachProvider).phase, TeachPhase.empty);
      expect(voice.said, isEmpty);
    });

    test('a server error (Brainy can not hear) shows the message and lets you try again', () async {
      api.error = ApiException('Brainy no puede oírte ahora. Inténtalo más tarde.', 503);
      final sub = c.listen(brainyTeachProvider, (_, __) {});
      addTearDown(sub.close);
      await c.read(brainyTeachProvider.notifier).start();
      final s = c.read(brainyTeachProvider);
      expect(s.phase, TeachPhase.idle);
      expect(s.status, 'Brainy no puede oírte ahora. Inténtalo más tarde.');
      expect(s.result, isNull);
    });
  });

  group('screen', () {
    void bigScreen(WidgetTester tester) {
      tester.view.physicalSize = const Size(1080, 4800);
      tester.view.devicePixelRatio = 2.625;
      addTearDown(tester.view.reset);
    }

    testWidgets('a wrong answer: Brainy did not understand and shows the easy definition', (tester) async {
      bigScreen(tester);
      final api = _FakeApi()
        ..result = const TeachResult(
            heard: 'an animal', result: 'wrong', say: "Hmm… I didn't understand.", definition: 'To take something and give it back.', translation: 'pedir prestado');
      final pet = PetState.tryParse(_pet(teach: {'due': 1, 'available': true}))!;
      await tester.pumpWidget(ProviderScope(
        overrides: [
          brainyTeachApiProvider.overrideWithValue(api),
          brainyVoiceProvider.overrideWithValue(_FakeVoice()),
          petProvider.overrideWith((ref) async => pet),
        ],
        child: MaterialApp(theme: W.theme(), home: BrainyTeachPage(pet: pet)),
      ));
      await tester.pump();
      await tester.pump();
      await tester.pump();
      expect(find.text('borrow'), findsOneWidget);
      expect(find.text('Brainy no lo entendió.'), findsOneWidget);
      expect(find.byKey(const ValueKey('teach-definition')), findsOneWidget);
      expect(find.text('To take something and give it back.'), findsOneWidget);
      expect(find.text('Terminar'), findsOneWidget);   // no next word
      expect(tester.takeException(), isNull);
    });

    Future<void> pumpHome(WidgetTester tester, PetState pet) async {
      bigScreen(tester);
      await tester.pumpWidget(ProviderScope(
        overrides: [
          brainyVoiceProvider.overrideWithValue(_FakeVoice()),
          petProvider.overrideWith((ref) async => pet),
        ],
        child: MaterialApp(theme: W.theme(), home: Scaffold(body: PetHome(pet: pet, onExercises: (_) async {}))),
      ));
      await tester.pump();
    }

    testWidgets('Modo Brainy shows «Enséñale una palabra» only when a word is due', (tester) async {
      await pumpHome(tester, PetState.tryParse(_pet(teach: {'due': 2, 'available': true}))!);
      expect(find.byKey(const ValueKey('pet-home-teach')), findsOneWidget);
      expect(find.text('Enséñale una palabra (2)'), findsOneWidget);
    });

    testWidgets('no due word, another course or an older server: no button (Modo Brainy as before)', (tester) async {
      for (final p in [_pet(teach: {'due': 0, 'available': true}), _pet(teach: {'due': 3, 'available': false}), _pet()]) {
        await pumpHome(tester, PetState.tryParse(p)!);
        expect(find.byKey(const ValueKey('pet-home-teach')), findsNothing);
      }
    });
  });
}
