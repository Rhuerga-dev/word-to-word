import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../../core/l10n/tr.dart';
import '../../../../core/routing/routes.dart';
import '../../../../core/theme/app_theme.dart';
import '../../../../core/widgets/w2w_loader.dart';
import '../../../look/presentation/screens/look_page.dart';
import '../../domain/entities/journey.dart';
import '../providers/journey_providers.dart';
import '../providers/stage_test_providers.dart';
import '../widgets/journey_texts.dart';

/// The test of a stage: ten pictures without help, and the server says whether you go on.
class StageTestPage extends ConsumerWidget {
  const StageTestPage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final s = ref.watch(stageTestProvider), c = ref.read(stageTestProvider.notifier);
    ref.listen(stageTestProvider.select((s) => s.phase), (_, phase) {
      if (phase == TestPhase.playing) {
        WidgetsBinding.instance.addPostFrameCallback((_) {
          if (context.mounted) c.playFirst();
        });
      }
    });
    final stage = ref.watch(journeyProvider).value?.journey?.stage;
    final result = s.result;
    return Scaffold(
      backgroundColor: W.callBg,
      appBar: AppBar(title: Text(tr('Prueba de la etapa')), backgroundColor: W.callBg),
      body: SafeArea(
        child: switch (s.phase) {
          // Without the chat not even 10 of 10 would pass: it is not started.
          TestPhase.intro when stage != null && !stage.test.ready => _Page(
              title: tr('Antes de la prueba te falta:'),
              lines: [for (final n in stage.test.needs) trKnown(n), if (stage.test.needs.isEmpty) tr('La prueba se abre cuando practiques un poco más.')],
              actions: [
                if (stage.test.needsChat) FilledButton(onPressed: () => context.pushReplacement(Routes.journeySession, extra: StepId.talk), child: Text(tr('Hablar con Brainy'))) else OutlinedButton(onPressed: () => context.canPop() ? context.pop() : context.go(Routes.me), child: Text(tr('Volver'))),
              ],
            ),
          TestPhase.expired => _Page(
              title: tr('Esta prueba caducó'),
              lines: [tr('Dura 60 minutos. Empieza otra cuando quieras.')],
              actions: [FilledButton(onPressed: c.again, child: Text(tr('Empezar otra')))],
            ),
          TestPhase.closed => _Page(
              title: tr('Esta prueba ya terminó'),
              lines: [tr('Mira en «Yo» en qué etapa estás.')],
              actions: [FilledButton(onPressed: () => context.canPop() ? context.pop() : context.go(Routes.me), child: Text(tr('Volver')))],
            ),
          TestPhase.intro => _Page(
              title: stage == null ? tr('Prueba de la etapa') : stageLine(stage),
              lines: [
                tr('Son 10. Di cada una lo antes que puedas.'),
                tr('Sin pistas y sin repetir. Pasas con {0} bien.', [8]),
                tr('Si no sale hoy, la repites cuando quieras.'),
              ],
              error: s.error,
              actions: [FilledButton(onPressed: c.start, child: Text(tr('Empezar la prueba')))],
            ),
          TestPhase.playing => LookGame(round: s.test!.round, onDone: (_) => c.finish(), onTestGone: c.gone),
          TestPhase.grading when s.error.isNotEmpty => _Page(
              title: tr('Tus respuestas están guardadas'),
              lines: [tr('No pude ver el resultado.')],
              error: s.error,
              actions: [FilledButton(onPressed: c.finish, child: Text(tr('Reintentar')))],
            ),
          TestPhase.result when result != null => _Result(result, practice: stage?.mainStep),
          _ => const Center(child: W2WLoader()),
        },
      ),
    );
  }
}

class _Result extends StatelessWidget {
  const _Result(this.r, {this.practice});
  final StageTestResult r;
  final StepId? practice;

  @override
  Widget build(BuildContext context) {
    final next = r.stage;
    final figures = [
      tr('{0} de {1} bien', [r.right, r.total]),
      if (r.avgReactionMs != null) tr('reacción {0}', [seconds(r.avgReactionMs!)]),
    ].join(' · ');
    return _Page(
      icon: r.passed ? Icons.emoji_events : Icons.replay,
      iconColor: r.passed ? W.yellowInk : W.accent,
      iconBack: r.passed ? W.yellow : W.ringLight,
      title: r.passed ? tr('¡Pasaste de etapa!') : tr('Casi. Todavía no.'),
      lines: [
        // The server's words already say what comes next, or what to practise.
        if (r.message.isNotEmpty) trKnown(r.message) else if (!r.passed) tr('Practica un poco y repítela cuando quieras.'),
        if (r.passed && r.message.isEmpty && next != null) tr('Ahora: {0}', [stageLine(next)]),
      ],
      foot: r.passed || r.message.isEmpty ? figures : '',   // when it is not passed, the server's words bring the numbers
      actions: r.passed
          ? [FilledButton(onPressed: () => context.go(Routes.today), child: Text(tr('Volver a Hoy')))]
          : [
              FilledButton(onPressed: () => context.pushReplacement(Routes.journeySession, extra: practice), child: Text(tr('Practicar ahora'))),
              const SizedBox(height: 8),
              OutlinedButton(onPressed: () => context.canPop() ? context.pop() : context.go(Routes.me), child: Text(tr('Volver'))),
            ],
    );
  }
}

/// Words in the middle and the buttons at the bottom.
class _Page extends StatelessWidget {
  const _Page({required this.title, required this.lines, required this.actions, this.error = '', this.foot = '', this.icon, this.iconColor, this.iconBack});
  final String title, error, foot;
  final List<String> lines;
  final List<Widget> actions;
  final IconData? icon;
  final Color? iconColor, iconBack;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.fromLTRB(24, 0, 24, 20),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Expanded(
            child: Center(
              child: SingleChildScrollView(
                child: Column(mainAxisSize: MainAxisSize.min, children: [
                  if (icon != null) ...[CircleAvatar(radius: 44, backgroundColor: iconBack, child: Icon(icon, size: 46, color: iconColor)), const SizedBox(height: 22)],
                  Text(title, textAlign: TextAlign.center, style: W.display(28)),
                  for (final l in lines) Padding(padding: const EdgeInsets.only(top: 10), child: Text(l, textAlign: TextAlign.center, style: const TextStyle(fontSize: 18, height: 1.35))),
                  if (foot.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 14), child: Text(foot, textAlign: TextAlign.center, style: const TextStyle(color: W.muted, fontWeight: FontWeight.w700))),
                  if (error.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 14), child: Text(error, textAlign: TextAlign.center, style: const TextStyle(color: W.bad))),
                ]),
              ),
            ),
          ),
          ...actions,
        ]),
      );
}
