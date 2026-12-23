// Irregular verbs by family: parsing, the family table and the game (family → past → server verdict).
import 'dart:math';
import 'dart:typed_data';

import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:word_to_word/core/routing/app_router.dart';
import 'package:word_to_word/core/routing/routes.dart';
import 'package:word_to_word/core/network/api_client.dart';
import 'package:word_to_word/core/services/audio_service.dart';
import 'package:word_to_word/features/verbs/data/verbs.dart';
import 'package:word_to_word/features/verbs/presentation/verbs_page.dart';

import 'support/test_fonts.dart';

final _json = <String, dynamic>{
  'rounds': 2,
  'spoken': true,
  'families': [
    {
      'id': 5, 'name': 'Suenan «ot»', 'pattern': 'buy → bought → bought', 'trick': 'El pasado suena «ot».',
      'dialogue': {'en': 'I *bought* it.', 'es': 'Lo compré.'},
      'verbs': [
        {'base': 'bring', 'past': 'brought', 'participle': 'brought', 'es': 'traer', 'family': 5, 'example': 'She *brought* a cake.', 'example_es': 'Trajo un pastel.', 'trap': 'No es «brang».'},
      ],
    },
    {
      'id': 2, 'name': 'i → a → u', 'pattern': 'sing → sang → sung', 'trick': 'Solo cambia la vocal.',
      'dialogue': {'en': 'We *sang*.', 'es': 'Cantamos.'},
      'verbs': [
        {'base': 'drink', 'past': 'drank', 'participle': 'drunk', 'es': 'beber', 'family': 2, 'example': 'I *drank* water.', 'example_es': 'Tomé agua.'},
      ],
    },
  ],
  'practice': [
    {'base': 'bring', 'past': 'brought', 'participle': 'brought', 'es': 'traer', 'family': 5, 'example': 'She *brought* a cake.', 'example_es': 'Trajo un pastel.', 'trap': 'No es «brang».'},
    {'base': 'drink', 'past': 'drank', 'participle': 'drunk', 'es': 'beber', 'family': 2, 'example': 'I *drank* water.', 'example_es': 'Tomé agua.'},
  ],
};

class _FakeAudio extends AppAudio {
  _FakeAudio() : super(Api());
  final said = <String>[];
  @override
  Future<void> say(String text, {String lang = 'en', bool slow = false}) async => said.add(text);
  @override
  void stopRecording() {}
  @override
  Future<Recording> record({int maxMs = 6000, int silenceMs = 1200, void Function()? onVoice, void Function()? onReady, int quietMs = 0}) async => Recording(Uint8List.fromList([1, 2, 3]), true, 900);
}

/// Server stand-in: right if the family and the past match, like the real one.
class _FakeRepo extends VerbsRepository {
  _FakeRepo() : super(Api());
  final sent = <String>[];

  VerbAnswer _verdict(String verb, int family, bool pastOk) {
    final v = VerbsData.fromJson(_json).practice.firstWhere((x) => x.base == verb);
    final ok = family == v.family && pastOk;
    return VerbAnswer(correct: ok, familyOk: family == v.family, pastOk: pastOk, verb: v, xp: ok ? 3 : 0, reviewAdded: !ok);
  }

  @override
  Future<VerbAnswer> answer(String verb, int family, String past) async {
    sent.add('$verb/$family/$past');
    return _verdict(verb, family, past.toLowerCase() == VerbsData.fromJson(_json).practice.firstWhere((x) => x.base == verb).past);
  }

  @override
  Future<VerbAnswer> answerSpoken(String verb, int family, Uint8List wav) async {
    sent.add('$verb/$family/audio');
    return _verdict(verb, family, true);
  }
}

Future<(_FakeAudio, _FakeRepo)> _pump(WidgetTester tester, Widget child) async {
  tester.view.physicalSize = const Size(1080, 2400);
  tester.view.devicePixelRatio = 2.625;
  addTearDown(tester.view.reset);
  final audio = _FakeAudio(), repo = _FakeRepo();
  await tester.pumpWidget(ProviderScope(
    overrides: [audioProvider.overrideWithValue(audio), verbsRepositoryProvider.overrideWithValue(repo)],
    child: MaterialApp(home: child),
  ));
  await tester.pumpAndSettle();
  return (audio, repo);
}

void main() {
  setUpAll(useTestFonts);

  test('parses the server answer', () {
    final d = VerbsData.fromJson(_json);
    expect(d.families.map((f) => f.id), [5, 2]);
    expect(d.family(5)!.verbs.single.trap, 'No es «brang».');
    expect(d.family(2)!.dialogueEn, 'We *sang*.');
    expect(d.practice.length, 2);
    expect(d.rounds, 2);
    expect(d.spoken, isTrue);
  });

  test('marked text: the *word* is highlighted and plain() drops the asterisks', () {
    expect(MarkedText.pieces('I *bought* it.'), [('I ', false), ('bought', true), (' it.', false)]);
    expect(MarkedText.plain('I *bought* it.'), 'I bought it.');
  });

  testWidgets('a family shows its trick and the three forms with audio', (tester) async {
    final (audio, _) = await _pump(tester, VerbFamilyPage(family: VerbsData.fromJson(_json).family(5)!));
    expect(find.text('El pasado suena «ot».'), findsOneWidget);
    expect(find.text('bring'), findsOneWidget);
    expect(find.text('brought'), findsNWidgets(2));
    expect(find.text('No es «brang».'), findsOneWidget);
    await tester.tap(find.byIcon(Icons.volume_up).first);
    expect(audio.said, ['bring']);
  });

  testWidgets('the list page opens with the families from the server', (tester) async {
    tester.view.physicalSize = const Size(1080, 2400);
    tester.view.devicePixelRatio = 2.625;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(ProviderScope(
      overrides: [verbsProvider.overrideWith((ref) async => VerbsData.fromJson(_json))],
      child: const MaterialApp(home: VerbsPage()),
    ));
    await tester.pumpAndSettle();
    expect(find.text('Suenan «ot»'), findsOneWidget);
    expect(find.text('sing → sang → sung'), findsOneWidget);
    expect(find.text('Jugar: ¿De qué familia es?'), findsOneWidget);
  });

  testWidgets('game: wrong family + typed past, then a spoken right answer', (tester) async {
    final (audio, repo) = await _pump(tester, VerbsGamePage(data: VerbsData.fromJson(_json), random: Random(1)));
    final first = find.text('bring').evaluate().isNotEmpty ? 'bring' : 'drink';

    // Round 1: pick the wrong family on purpose, then type the right past.
    final wrongPattern = first == 'bring' ? 'sing → sang → sung' : 'buy → bought → bought';
    await tester.tap(find.text(wrongPattern));
    await tester.pumpAndSettle();
    expect(find.textContaining('Es de la familia'), findsOneWidget);
    await tester.enterText(find.byType(TextField), first == 'bring' ? 'brought' : 'drank');
    await tester.tap(find.text('Comprobar'));
    await tester.pumpAndSettle();
    expect(find.text('Casi. Así es:'), findsOneWidget);
    expect(find.text('Lo añadí a tus repasos: volverá mañana en tus fichas.'), findsOneWidget);
    await tester.tap(find.text('Siguiente'));
    await tester.pumpAndSettle();

    // Round 2: right family, said with the microphone.
    final second = first == 'bring' ? 'drink' : 'bring';
    await tester.tap(find.text(second == 'bring' ? 'buy → bought → bought' : 'sing → sang → sung'));
    await tester.pumpAndSettle();
    expect(find.textContaining('Familia correcta'), findsOneWidget);
    await tester.tap(find.text('Decirlo'));
    await tester.pumpAndSettle();
    expect(find.text('✓ ¡Bien! +3 XP'), findsOneWidget);
    expect(audio.said.last, second == 'bring' ? 'brought' : 'drank');
    expect(repo.sent.last, endsWith('/audio'));
    await tester.tap(find.text('Siguiente'));
    await tester.pumpAndSettle();

    expect(find.text('1 de 2'), findsOneWidget);
    expect(find.text('+3 XP'), findsOneWidget);
  });

  group('navigation (go_router)', () {
    Future<GoRouter> pumpRouter(WidgetTester tester, {String start = Routes.verbs, Object? extra}) async {
      tester.view.physicalSize = const Size(1080, 2400);
      tester.view.devicePixelRatio = 2.625;
      addTearDown(tester.view.reset);
      final router = GoRouter(initialLocation: start, initialExtra: extra, routes: [verbsRoute()]);
      addTearDown(router.dispose);
      await tester.pumpWidget(ProviderScope(
        overrides: [
          verbsProvider.overrideWith((ref) async => VerbsData.fromJson(_json)),
          audioProvider.overrideWithValue(_FakeAudio()),
          verbsRepositoryProvider.overrideWithValue(_FakeRepo()),
        ],
        child: MaterialApp.router(routerConfig: router),
      ));
      await tester.pumpAndSettle();
      return router;
    }

    testWidgets('a family opens on top of the list, and back returns to the list', (tester) async {
      final router = await pumpRouter(tester);
      await tester.tap(find.text('Suenan «ot»'));
      await tester.pumpAndSettle();
      expect(find.byType(VerbFamilyPage), findsOneWidget);
      expect(router.state.matchedLocation, Routes.verbsFamily);
      expect(find.text('El pasado suena «ot».'), findsOneWidget);

      router.pop();
      await tester.pumpAndSettle();
      expect(find.byType(VerbFamilyPage), findsNothing);
      expect(find.text('Jugar: ¿De qué familia es?'), findsOneWidget);
    });

    testWidgets('the play button opens the game with the same data', (tester) async {
      final router = await pumpRouter(tester);
      await tester.tap(find.text('Jugar: ¿De qué familia es?'));
      await tester.pumpAndSettle();
      expect(find.byType(VerbsGamePage), findsOneWidget);
      expect(router.state.matchedLocation, Routes.verbsGame);
    });

    testWidgets('without its data (for example from a link) the game and a family go back to the list', (tester) async {
      await pumpRouter(tester, start: Routes.verbsGame);
      expect(find.byType(VerbsGamePage), findsNothing);
      expect(find.byType(VerbsPage), findsOneWidget);
    });

    testWidgets('a family link without data also goes back to the list', (tester) async {
      await pumpRouter(tester, start: Routes.verbsFamily, extra: 'not a family');
      expect(find.byType(VerbFamilyPage), findsNothing);
      expect(find.byType(VerbsPage), findsOneWidget);
    });
  });
}
