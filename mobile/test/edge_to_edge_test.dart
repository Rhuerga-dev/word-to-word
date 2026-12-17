import 'dart:io';

import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:word_to_word/core/theme/system_bars.dart';
import 'package:word_to_word/core/widgets/feedback_bar.dart';
import 'package:word_to_word/core/widgets/step_page.dart';

/// Edge-to-edge (Android 15+): the app draws behind the system bars, so the bottom buttons
/// must add the height of the gesture/navigation bar themselves.
void main() {
  const gestureBar = 48.0;

  Widget phone(Widget child) => ProviderScope(
        child: MaterialApp(
          home: MediaQuery(
            data: const MediaQueryData(size: Size(400, 800), padding: EdgeInsets.only(top: 24, bottom: gestureBar), viewPadding: EdgeInsets.only(top: 24, bottom: gestureBar)),
            child: Scaffold(body: child),
          ),
        ),
      );

  testWidgets('bottom buttons of a step stay above the gesture bar', (tester) async {
    await tester.pumpWidget(phone(StepPage(bottom: bottomPad(FilledButton(onPressed: () {}, child: const Text('Go'))), children: const [Text('x')])));
    final button = tester.getRect(find.byType(FilledButton));
    expect(_screenBottom(tester) - button.bottom, 16 + gestureBar);
  });

  testWidgets('a step without bottom bar keeps the end of its list clear of the gesture bar', (tester) async {
    await tester.pumpWidget(phone(const StepPage(children: [Text('x')])));
    final list = tester.widget<ListView>(find.byType(ListView));
    expect((list.padding! as EdgeInsets).bottom, 22 + gestureBar);
  });

  testWidgets('the feedback strip reaches the edge but its button does not', (tester) async {
    await tester.pumpWidget(phone(Align(alignment: Alignment.bottomCenter, child: FeedbackBar(ok: true, title: 'OK', onNext: () {}))));
    final button = tester.getRect(find.byType(FilledButton));
    expect(_screenBottom(tester) - button.bottom, 22 + gestureBar);
    expect(tester.getRect(find.byType(FeedbackBar)).bottom, _screenBottom(tester));
  });

  test('system bars are transparent, with readable icons', () {
    for (final s in [SystemBars.dark, SystemBars.light]) {
      expect(s.statusBarColor, Colors.transparent);
      expect(s.systemNavigationBarColor, Colors.transparent);
    }
    expect(SystemBars.dark.statusBarIconBrightness, Brightness.dark);
    expect(SystemBars.light.statusBarIconBrightness, Brightness.light);
  });

  test('MainActivity turns edge-to-edge on for every Android version', () {
    final activity = File('android/app/src/main/kotlin/dev/huergalabs/word_to_word/MainActivity.kt').readAsStringSync();
    expect(activity, contains('WindowCompat.enableEdgeToEdge(window)'));
  });
}

double _screenBottom(WidgetTester tester) => tester.getRect(find.byType(Scaffold)).bottom;
