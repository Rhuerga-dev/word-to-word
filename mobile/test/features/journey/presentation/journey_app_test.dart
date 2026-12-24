// The switch between the two apps, and the three tabs: the real app with a fake path.
import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:word_to_word/core/network/api_client.dart';
import 'package:word_to_word/core/widgets/w2w_loader.dart';
import 'package:word_to_word/features/journey/domain/entities/journey.dart';
import 'package:word_to_word/features/journey/presentation/screens/journey_practice_page.dart';
import 'package:word_to_word/features/journey/presentation/screens/journey_session_page.dart';
import 'package:word_to_word/features/journey/presentation/screens/journey_today_page.dart';
import 'package:word_to_word/features/journey/presentation/screens/me_page.dart';
import 'package:word_to_word/features/journey/presentation/screens/stage_test_page.dart';
import 'package:word_to_word/features/journey/presentation/widgets/talk_step.dart';
import 'package:word_to_word/features/look/presentation/screens/look_page.dart';
import 'package:word_to_word/features/path/presentation/path_page.dart';
import 'package:word_to_word/features/pet/presentation/pet_page.dart';
import 'package:word_to_word/features/practice/presentation/practice_page.dart';
import 'package:word_to_word/features/progress/presentation/progress_page.dart';
import 'package:word_to_word/features/session/data/word_card.dart';
import 'package:word_to_word/features/session/presentation/session_page.dart';
import 'package:word_to_word/features/settings/presentation/settings_page.dart';
import 'package:word_to_word/features/today/presentation/today_page.dart';
import 'package:word_to_word/features/verbs/presentation/verbs_page.dart';
import 'package:word_to_word/features/words/presentation/words_page.dart';

import '../support/journey_fakes.dart';

void main() {
  setUpAll(prepareApp);

  List<String> tabs(WidgetTester t) => [for (final d in t.widgetList<NavigationDestination>(find.byType(NavigationDestination))) d.label];
  Future<void> back(JourneyApp a) => a.tap(find.byType(BackButton).last);
  FakeJourneyRepo repoOf(Map<String, dynamic> json) => FakeJourneyRepo(now: journeyOf(json));

  group('the switch', () {
    testWidgets('404: the 5 tabs and the same screens as always', (t) async {
      final a = JourneyApp(t, repo: FakeJourneyRepo());
      await a.open();
      expect(tabs(t), ['Hoy', 'Camino', 'Practicar', 'Progreso', 'Ajustes']);
      expect(find.byType(TodayPage), findsOneWidget);
      expect(find.text('Empezar la sesión'), findsOneWidget);
      for (final (tab, page) in [('Camino', PathPage), ('Practicar', PracticePage), ('Progreso', ProgressPage), ('Ajustes', SettingsPage)]) {
        await a.tab(tab);
        expect(find.byType(page), findsOneWidget, reason: tab);
      }
      expect(find.byType(JourneyTodayPage), findsNothing);
      expect(find.byType(MePage), findsNothing);
      await a.close();
    });

    testWidgets('it answers: 3 tabs', (t) async {
      final a = JourneyApp(t);
      await a.open();
      expect(tabs(t), ['Hoy', 'Practicar', 'Yo']);
      expect(find.byType(JourneyTodayPage), findsOneWidget);
      expect(find.byType(TodayPage), findsNothing);
      await a.tab('Practicar');
      expect(find.byType(JourneyPracticePage), findsOneWidget);
      await a.tab('Yo');
      expect(find.byType(MePage), findsOneWidget);
      expect(t.takeException(), isNull);
      await a.close();
    });

    testWidgets('first time: the loader, never the 5 tabs before the 3', (t) async {
      final repo = repoOf(journeyJson())..hold = Completer();
      final a = JourneyApp(t, repo: repo);
      await a.open();
      expect(find.byType(NavigationBar), findsNothing);
      expect(find.byType(W2WLoadingScreen), findsOneWidget);
      repo.hold!.complete();
      await a.settle();
      expect(tabs(t), hasLength(3));
      await a.close();
    });

    testWidgets('it opens in the last mode without waiting for the server, also offline', (t) async {
      final repo = FakeJourneyRepo(kept: JourneyAnswer(journeyOf(journeyJson())), error: ApiException('Sin conexión'))..hold = Completer();
      final a = JourneyApp(t, repo: repo);
      await a.open(wait: false);
      for (var i = 0; i < 12; i++) {
        await t.pump(const Duration(milliseconds: 16));
        expect(find.text('Camino'), findsNothing);
      }
      expect(tabs(t), hasLength(3));
      repo.hold!.complete();
      await a.settle();
      expect(tabs(t), hasLength(3));
      expect(find.textContaining('Para hablar hace falta internet'), findsOneWidget);
      await a.shot('hoy-sin-internet');
      await a.close();
    });

    testWidgets('a slow server the first time does not hold the app forever: the usual one', (t) async {
      final a = JourneyApp(t, repo: repoOf(journeyJson())..hold = Completer());
      await a.open();
      await t.pump(const Duration(seconds: 9));
      await a.settle();
      expect(tabs(t), hasLength(5));
      await a.close();
    });

    testWidgets('another account: its own mode', (t) async {
      final a = JourneyApp(t);
      await a.open();
      expect(tabs(t), hasLength(3));
      a.auth.become(null);
      await a.settle();
      expect(find.byType(NavigationBar), findsNothing);
      a.repo.now = null;
      a.auth.become(2);
      await a.settle();
      expect(tabs(t), hasLength(5));
      expect(find.text('Empezar la sesión'), findsOneWidget);
      await a.close();
    });

    testWidgets('switched off while «Yo» is open: the 5 tabs, in Hoy', (t) async {
      final a = JourneyApp(t);
      await a.open();
      await a.tab('Yo');
      a.repo.now = null;
      await t.fling(find.byType(ListView).last, const Offset(0, 400), 1200);   // pull to refresh
      await a.settle(12);
      expect(tabs(t), hasLength(5));
      expect(find.text('Empezar la sesión'), findsOneWidget);
      expect(t.takeException(), isNull);
      await a.close();
    });
  });

  group('Hoy', () {
    testWidgets('new day: where you are, one button and the four steps', (t) async {
      final a = JourneyApp(t);
      await a.open();
      expect(find.text('Etapa 3 · Contar qué está pasando'), findsOneWidget);
      expect(find.text('24 de 100'), findsOneWidget);
      expect(find.widgetWithText(FilledButton, 'Empezar'), findsOneWidget);
      for (final s in ['Imágenes', 'Frases', 'Úsalo con Brainy', 'Lo que fallaste', '2 min', '3 min', '4 min', '1 min']) {
        expect(find.text(s), findsOneWidget, reason: s);
      }
      expect(find.byType(OutlinedButton), findsNothing);   // no suggestion, no second button
      await a.shot('hoy-nuevo');
      await a.close();
    });

    testWidgets('half done: «Seguir»; an empty step says so', (t) async {
      final a = JourneyApp(t, repo: repoOf(journeyJson(done: {'images', 'sentences'}, mistakes: false, suggestion: true)));
      await a.open();
      expect(find.widgetWithText(FilledButton, 'Seguir'), findsOneWidget);
      expect(find.text('Nada hoy'), findsOneWidget);
      expect(find.byIcon(Icons.check), findsNWidgets(2));
      await a.shot('hoy-a-medias');
      await a.close();
    });

    testWidgets('done: calm, with an optional round of the main step of the stage', (t) async {
      final a = JourneyApp(t, repo: repoOf(journeyJson(done: {'images', 'sentences', 'talk', 'mistakes'})));
      await a.open();
      expect(find.text('Listo por hoy'), findsOneWidget);
      expect(find.byType(FilledButton), findsNothing);
      await a.shot('hoy-terminado');
      await a.tap(find.text('Otra ronda'));
      expect(find.byType(JourneySessionPage), findsOneWidget);
      expect(a.sentences.rounds, 1);
      await a.close();
    });

    testWidgets('Brainy cannot chat today: it says so, without a tick or minutes', (t) async {
      final a = JourneyApp(t, repo: repoOf(journeyJson(resting: true)));
      await a.open();
      expect(find.text('Brainy descansa hoy'), findsOneWidget);
      expect(find.text('4 min'), findsNothing);
      expect(find.byIcon(Icons.check), findsNothing);
      await a.close();
    });

    testWidgets('the suggestion: its why, «Ahora no» takes it away, and without internet it stays', (t) async {
      final repo = repoOf(journeyJson(suggestion: true))..suggestionError = ApiException('Sin conexión');
      final a = JourneyApp(t, repo: repo);
      await a.open();
      expect(find.text('Te faltó en 4 de tus últimas 10 frases.'), findsOneWidget);
      await a.tap(find.text('Ahora no'));
      expect(find.text('Para esto hace falta internet.'), findsOneWidget);
      repo
        ..suggestionError = null
        ..now = journeyOf(journeyJson());
      await a.tap(find.text('Ahora no'));
      expect(repo.answers, [('missing-is', false)]);
      expect(find.text('Ahora no'), findsNothing);
      await a.close();
    });

    testWidgets('«Sí, hagámoslo» opens what it proposes, only that', (t) async {
      final a = JourneyApp(t, repo: repoOf(journeyJson(done: {'sentences'}, suggestion: true)));
      await a.open();
      await a.tap(find.text('Sí, hagámoslo'));
      expect(a.repo.answers, [('missing-is', true)]);
      expect(a.sentences.rounds, 1);
      expect(find.byType(LookRoundView), findsOneWidget);
      await a.playRound();
      await a.settle();
      expect(find.text('Listo'), findsOneWidget);   // and not the next step
      await a.close();
    });

    testWidgets('it can also propose the test, a sound or the mistakes; what it does not know can only be put away', (t) async {
      for (final (action, page) in [('test', StageTestPage), ('sounds', SessionPage), ('mistakes', JourneySessionPage)]) {
        final a = JourneyApp(t, repo: repoOf(journeyJson(suggestion: true, action: action, unlocked: true, needs: const [])));
        await a.open();
        await a.tap(find.text('Sí, hagámoslo'));
        expect(find.byType(page), findsOneWidget, reason: action);
        expect(t.takeException(), isNull);
        await a.close();
      }
      final a = JourneyApp(t, repo: repoOf(journeyJson(suggestion: true, action: 'dance')));
      await a.open();
      expect(find.text('Sí, hagámoslo'), findsNothing);
      expect(find.text('Ahora no'), findsOneWidget);
      await a.close();
    });
  });

  testWidgets('Practicar: three groups and everything opens', (t) async {
    final a = JourneyApp(t, spoken: const [Mistake(id: 1, said: 'I have 30 years', correct: 'I am 30 years old')]);
    await a.open(size: const Size(390, 1500));
    await a.tab('Practicar');
    for (final g in ['Hablar', 'Palabras', 'Oído']) {
      expect(find.text(g), findsOneWidget, reason: g);
    }
    await a.shot('practicar');
    for (final (tile, page) in [
      ('Frases', LookPage), ('Hablar con Brainy', PetPage), ('Tus errores', SessionPage), ('Narración', SessionPage), ('Clase completa', ClassicTodayPage),
      ('Mira y dilo', LookPage), ('Fichas', WordsPage), ('Verbos irregulares', VerbsPage), ('Sonidos', SessionPage),
    ]) {
      await a.tap(find.text(tile).first);
      expect(find.byType(page), findsOneWidget, reason: tile);
      page == SessionPage ? await a.tap(find.byTooltip('Salir')) : await back(a);
      expect(find.byType(page), findsNothing, reason: 'back from $tile');
    }
    await a.close();
  });

  group('Yo', () {
    testWidgets('the ten stages: done, current with what is missing, locked and soon', (t) async {
      final a = JourneyApp(t);
      await a.open(size: const Size(390, 1500));
      await a.tab('Yo');
      expect(find.text('Próximamente'), findsNWidgets(6));
      expect(find.text('Para pasar de etapa te falta:'), findsOneWidget);
      expect(find.text('• Habla un rato con Brainy'), findsOneWidget);
      expect(find.text('Hacer la prueba'), findsNothing);
      await a.shot('yo');
      await a.close();
    });

    testWidgets('only the chat is missing: no test yet, but the way to the chat', (t) async {
      final a = JourneyApp(t, repo: repoOf(journeyJson(unlocked: true, needs: const ['Habla un rato con Brainy'])));
      await a.open();
      await a.tab('Yo');
      expect(find.text('Hacer la prueba'), findsNothing);
      await a.tap(find.text('Hablar con Brainy'));
      expect(find.byType(TalkStep), findsOneWidget);
      await a.close();
    });

    testWidgets('what had its own tab opens from here, and leaving the account from Ajustes goes to the login', (t) async {
      final a = JourneyApp(t, repo: repoOf(journeyJson(unlocked: true, needs: const [])));
      await a.open(size: const Size(390, 1500));
      await a.tab('Yo');
      expect(find.text('Hacer la prueba'), findsOneWidget);
      for (final (tile, page) in [('Progreso', ProgressPage), ('Unidades', PathPage), ('Ajustes', SettingsPage)]) {
        await a.tap(find.text(tile));
        expect(find.byType(page), findsOneWidget, reason: tile);
        await back(a);
        expect(find.byType(page), findsNothing);
      }
      await a.tap(find.textContaining('Pipo ·'));
      expect(find.byType(PetPage), findsOneWidget);
      await back(a);
      await a.tap(find.byTooltip('Ajustes'));
      await t.scrollUntilVisible(find.textContaining('Tu pantalla principal sigue siendo Hoy'), 300, scrollable: find.byType(Scrollable).last);
      a.auth.become(null);
      await a.settle();
      expect(find.byType(SettingsPage), findsNothing);
      expect(find.byType(NavigationBar), findsNothing);
      await a.close();
    });
  });

  testWidgets('a small phone with very large text: nothing overflows and the targets are ≥ 44', (t) async {
    final a = JourneyApp(t, repo: repoOf(journeyJson(unlocked: true, needs: const [], suggestion: true)));
    await a.open(size: const Size(320, 568), textScale: 2);
    await a.shot('hoy-320-letra-grande');
    await expectLater(t, meetsGuideline(iOSTapTargetGuideline));
    for (final tab in ['Practicar', 'Yo']) {
      await a.tab(tab);
      await a.shot('$tab-320-letra-grande');
      await expectLater(t, meetsGuideline(iOSTapTargetGuideline));
      for (var i = 0; i < 5; i++) {
        await t.drag(find.byType(ListView).last, const Offset(0, -400));
        await a.settle(2);
        expect(t.takeException(), isNull);
      }
    }
    await a.close();
  });
}
