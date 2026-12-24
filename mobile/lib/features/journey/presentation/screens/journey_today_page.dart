import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../../core/l10n/tr.dart';
import '../../../../core/routing/routes.dart';
import '../../../../core/theme/app_theme.dart';
import '../../../auth/presentation/auth_controller.dart';
import '../../domain/entities/journey.dart';
import '../providers/journey_providers.dart';
import '../widgets/journey_texts.dart';
import '../widgets/suggestion_card.dart';

/// Hoy: where you are, one button and what it brings. If something comes in here, something goes out.
class JourneyTodayPage extends ConsumerStatefulWidget {
  const JourneyTodayPage({super.key});

  @override
  ConsumerState<JourneyTodayPage> createState() => _JourneyTodayPageState();
}

class _JourneyTodayPageState extends ConsumerState<JourneyTodayPage> {
  late final AppLifecycleListener _life;

  @override
  void initState() {
    super.initState();
    // Back after a while (perhaps another day): what is done today may have changed.
    _life = AppLifecycleListener(onResume: () => unawaited(ref.read(journeyProvider.notifier).refresh()));
  }

  @override
  void dispose() {
    _life.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final answer = ref.watch(journeyProvider).value;
    final j = answer?.journey;
    if (j == null) return const SizedBox.shrink();
    final name = ref.watch(authControllerProvider).value?.firstName ?? '', hour = DateTime.now().hour;
    final hello = hour < 12 ? tr('Buenos días') : (hour < 20 ? tr('Buenas tardes') : tr('Buenas noches'));
    final suggestion = j.openSuggestion;
    return RefreshIndicator(
      onRefresh: () => ref.read(journeyProvider.notifier).refresh(),
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(22, 20, 22, 24),
        children: [
          Text(name.isEmpty ? hello : '$hello, $name', style: const TextStyle(fontSize: 17, color: W.muted)),
          const SizedBox(height: 6),
          Text(stageLine(j.stage), style: W.display(24)),
          const SizedBox(height: 14),
          PathBar(percent: j.stage.percent),
          const SizedBox(height: 30),
          if (j.status == DayStatus.done)
            _DoneToday(onAgain: () => context.push(Routes.journeySession, extra: j.stage.mainStep))
          else
            FilledButton(
              key: const ValueKey('journey-start'),
              style: FilledButton.styleFrom(
                backgroundColor: W.yellow,
                foregroundColor: W.yellowInk,
                shape: const StadiumBorder(),
                minimumSize: const Size.fromHeight(68),
                textStyle: W.display(22),
              ),
              onPressed: () => context.push(Routes.journeySession),
              child: Text(j.status == DayStatus.halfway ? tr('Seguir') : tr('Empezar')),
            ),
          if (answer!.offline) ...[
            const SizedBox(height: 10),
            Text(tr('Para hablar hace falta internet. Tus fichas (Practicar) funcionan sin él.'), textAlign: TextAlign.center, style: const TextStyle(color: W.muted)),
          ],
          const SizedBox(height: 26),
          for (final s in j.steps) _StepLine(s),
          if (suggestion != null) ...[const SizedBox(height: 22), SuggestionCard(key: ValueKey(suggestion.id), suggestion: suggestion)],
        ],
      ),
    );
  }
}

/// The thin bar of the whole path, 0 to 100.
class PathBar extends StatelessWidget {
  const PathBar({super.key, required this.percent});
  final int percent;

  @override
  Widget build(BuildContext context) => Row(children: [
        Expanded(child: LinearProgressIndicator(value: percent / 100, minHeight: 6, color: W.accent, backgroundColor: W.line, borderRadius: BorderRadius.circular(3), semanticsLabel: tr('Tu camino'))),
        const SizedBox(width: 12),
        Text(tr('{0} de 100', [percent]), style: const TextStyle(color: W.muted, fontWeight: FontWeight.w700)),
      ]);
}

class _DoneToday extends StatelessWidget {
  const _DoneToday({required this.onAgain});
  final VoidCallback onAgain;

  @override
  Widget build(BuildContext context) => Column(children: [
        const CircleAvatar(radius: 30, backgroundColor: Color(0xFFE5F4EA), child: Icon(Icons.check, size: 32, color: W.good)),
        const SizedBox(height: 12),
        Text(tr('Listo por hoy'), textAlign: TextAlign.center, style: W.display(26)),
        const SizedBox(height: 4),
        Text(tr('Mañana hay más. Descansar también ayuda a aprender.'), textAlign: TextAlign.center, style: const TextStyle(color: W.muted, height: 1.4)),
        const SizedBox(height: 12),
        OutlinedButton(onPressed: onAgain, child: Text(tr('Otra ronda'))),
      ]);
}

class _StepLine extends StatelessWidget {
  const _StepLine(this.step);
  final JourneyStep step;

  @override
  Widget build(BuildContext context) {
    final off = step.empty || step.done;
    return Semantics(
      label: step.done && !step.empty ? tr('Hecho') : null,
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 9),
        child: Row(children: [
          Container(
            width: 26,
            height: 26,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: step.done && !step.empty ? W.good : null,
              border: step.done && !step.empty ? null : Border.all(color: const Color(0xFFB9C4D2), width: 2),
            ),
            child: step.done && !step.empty ? const Icon(Icons.check, size: 16, color: Colors.white) : null,
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(tr(step.title), style: TextStyle(fontSize: 17, color: off ? W.muted : W.ink)),
              if (step.unavailable) Text(tr('Brainy descansa hoy'), style: const TextStyle(color: W.muted, fontSize: 14)),
            ]),
          ),
          const SizedBox(width: 8),
          if (!step.unavailable) Text(step.empty ? tr('Nada hoy') : tr('{0} min', [step.minutes]), style: const TextStyle(color: W.muted)),
        ]),
      ),
    );
  }
}
