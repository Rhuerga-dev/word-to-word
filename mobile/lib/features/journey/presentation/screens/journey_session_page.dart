import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../../core/l10n/tr.dart';
import '../../../../core/routing/routes.dart';
import '../../../../core/theme/app_theme.dart';
import '../../../../core/widgets/w2w_loader.dart';
import '../../../look/domain/entities/look.dart';
import '../../../look/presentation/screens/look_page.dart';
import '../../domain/entities/journey.dart';
import '../../domain/usecases/closing_words.dart';
import '../providers/journey_providers.dart';
import '../providers/journey_session_providers.dart';
import '../widgets/journey_texts.dart';
import '../widgets/mistakes_step.dart';
import '../widgets/talk_step.dart';

/// «Empezar»: the steps left today, one after another, with the screens that already exist.
class JourneySessionPage extends ConsumerWidget {
  const JourneySessionPage({super.key, this.only});

  /// Just this step, done or not («Otra ronda», a suggestion).
  final StepId? only;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final s = ref.watch(sittingProvider(only)), c = ref.read(sittingProvider(only).notifier);
    // Brainy cannot chat today: its step is skipped, and that is said once.
    final resting = (ref.watch(journeyProvider).value?.journey?.steps.any((x) => x.unavailable) ?? false) ? tr('Brainy descansa hoy. Mañana hablas con él.') : null;
    final step = s.step, doing = s.phase == SittingPhase.step && step != null;
    return Scaffold(
      backgroundColor: W.callBg,
      body: SafeArea(
        bottom: false,
        child: Column(children: [
          if (s.phase != SittingPhase.end) _Header(title: doing ? tr(step.title) : '', place: doing && only == null ? _place(ref, step.id) : null),
          Expanded(
            child: switch (s.phase) {
              SittingPhase.step => KeyedSubtree(key: ValueKey(step!.id), child: _step(step, c)),
              SittingPhase.saving => const Center(child: W2WLoader()),
              SittingPhase.handover => _Handover(next: step!.id, note: step.id == StepId.mistakes ? resting : null, onGo: c.go),
              SittingPhase.end => _End(words: ClosingWords.of(s.results), note: s.results.containsKey(StepId.mistakes) || only != null ? null : resting),
            },
          ),
        ]),
      ),
    );
  }

  /// «Paso 2 de 4»: the empty steps do not count.
  String? _place(WidgetRef ref, StepId id) {
    final steps = [for (final s in ref.read(journeyProvider).value?.journey?.steps ?? const <JourneyStep>[]) if (!s.empty) s.id];
    final at = steps.indexOf(id);
    return at < 0 ? null : tr('Paso {0} de {1}', [at + 1, steps.length]);
  }

  Widget _step(JourneyStep step, SittingController c) {
    void round(LookSummary sum) => c.stepDone(StepResult.ofRound(sum));
    return switch (step.id) {
      StepId.images => SafeArea(top: false, child: LookRoundView(kind: LookKind.words, onDone: round)),
      StepId.sentences => SafeArea(top: false, child: LookRoundView(kind: LookKind.sentences, onDone: round)),
      StepId.talk => TalkStep(step: step, onDone: (turns) => c.stepDone(StepResult(turns: turns))),
      StepId.mistakes => MistakesStep(onDone: c.stepDone),
    };
  }
}

class _Header extends StatelessWidget {
  const _Header({required this.title, this.place});
  final String title;
  final String? place;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.fromLTRB(8, 8, 20, 4),
        child: Row(children: [
          IconButton(tooltip: tr('Dejarlo por ahora'), icon: const Icon(Icons.close), onPressed: () => context.canPop() ? context.pop() : context.go(Routes.today)),
          // Wrap: with a large system text the place goes under the title.
          Expanded(
            child: Wrap(alignment: WrapAlignment.spaceBetween, crossAxisAlignment: WrapCrossAlignment.center, spacing: 12, children: [
              Text(title, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 17)),
              if (place != null) Text(place!, style: const TextStyle(color: W.muted)),
            ]),
          ),
        ]),
      );
}

class _Handover extends StatelessWidget {
  const _Handover({required this.next, this.note, required this.onGo});
  final StepId next;
  final String? note;
  final VoidCallback onGo;

  @override
  Widget build(BuildContext context) => _Calm(
        button: FilledButton(onPressed: onGo, child: Text(tr('Seguir'))),
        children: [
          Text(tr('Bien.'), textAlign: TextAlign.center, style: W.display(34)),
          const SizedBox(height: 6),
          Text(handoverText(next), textAlign: TextAlign.center, style: const TextStyle(fontSize: 20, color: W.muted)),
          if (note != null) _Note(note!),
        ],
      );
}

class _End extends StatelessWidget {
  const _End({required this.words, this.note});
  final ClosingWords words;
  final String? note;

  @override
  Widget build(BuildContext context) => _Calm(
        button: FilledButton(onPressed: () => context.go(Routes.today), child: Text(tr('Volver a Hoy'))),
        children: [
          Text(tr('Listo'), textAlign: TextAlign.center, style: W.display(34)),
          const SizedBox(height: 10),
          Text(praiseText(words), textAlign: TextAlign.center, style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
          const SizedBox(height: 10),
          Text(tomorrowText(words), textAlign: TextAlign.center, style: const TextStyle(fontSize: 17, color: W.muted, height: 1.4)),
          if (note != null) _Note(note!),
        ],
      );
}

class _Note extends StatelessWidget {
  const _Note(this.text);
  final String text;

  @override
  Widget build(BuildContext context) => Padding(padding: const EdgeInsets.only(top: 16), child: Text(text, textAlign: TextAlign.center, style: const TextStyle(color: W.muted)));
}

/// A tick, a few words in the middle and one button at the bottom. It scrolls when the text is very large.
class _Calm extends StatelessWidget {
  const _Calm({required this.children, required this.button});
  final List<Widget> children;
  final Widget button;

  @override
  Widget build(BuildContext context) => Padding(
        padding: EdgeInsets.fromLTRB(24, 0, 24, 20 + MediaQuery.paddingOf(context).bottom),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Expanded(
            child: Center(
              child: SingleChildScrollView(
                child: Column(mainAxisSize: MainAxisSize.min, children: [
                  const CircleAvatar(radius: 44, backgroundColor: W.yellow, child: Icon(Icons.check, size: 46, color: W.yellowInk)),
                  const SizedBox(height: 22),
                  ...children,
                ]),
              ),
            ),
          ),
          button,
        ]),
      );
}
