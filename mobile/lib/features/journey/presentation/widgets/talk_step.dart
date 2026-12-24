import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../../core/l10n/tr.dart';
import '../../../../core/services/audio_service.dart';
import '../../../../core/theme/app_theme.dart';
import '../../../../core/widgets/w2w_loader.dart';
import '../../../pet/data/pet.dart';
import '../../../pet/presentation/brainy_room.dart';
import '../../../pet/presentation/brainy_talk_controller.dart';
import '../../../pet/presentation/pet_figure.dart';
import '../../../pet/presentation/pet_providers.dart';
import '../../domain/entities/journey.dart';
import '../providers/journey_providers.dart';

/// «Úsalo con Brainy»: the usual chat with the topic of the step (the server tells Brainy about it), until
/// [JourneyStep.goalTurns] answers. The server counts them: one word alone may not be an answer.
class TalkStep extends ConsumerStatefulWidget {
  const TalkStep({super.key, required this.step, required this.onDone});
  final JourneyStep step;

  /// With the answers given now.
  final void Function(int turns) onDone;

  @override
  ConsumerState<TalkStep> createState() => _TalkStepState();
}

class _TalkStepState extends ConsumerState<TalkStep> {
  late final AppAudio _audio = ref.read(audioProvider);

  @override
  void initState() {
    super.initState();
    _audio;   // taken now: ref cannot be used in dispose
  }

  @override
  void dispose() {
    _audio.stopVoice();   // Brainy must not keep talking over the next step
    super.dispose();
  }

  /// What Brainy says first here; like everything it says, in English.
  static const _hello = "Hi! Let's talk about this. You start!";
  String? get _opener => widget.step.topic.isEmpty ? null : _hello;

  @override
  Widget build(BuildContext context) {
    final pet = ref.watch(petProvider), p = pet.value;
    if (p == null && pet.isLoading) return const Center(child: W2WLoader());
    final talk = p?.talk;
    if (p == null || talk == null) return _cannot(tr('Brainy no puede hablar ahora.'));
    return _chat(p, talk);
  }

  Widget _chat(PetState pet, PetTalkInfo talk) {
    int replies(BrainyTalkState? s) => s == null ? 0 : s.messages.where((m) => !m.me).length;
    ref.listen(brainyTalkProvider, (before, now) {
      if (replies(now) > replies(before)) ref.read(journeyProvider.notifier).refresh();
    });
    final s = ref.watch(brainyTalkProvider), goal = widget.step.goalTurns < 1 ? 1 : widget.step.goalTurns;
    final live = ref.watch(journeyProvider).value?.journey?.steps.where((x) => x.id == StepId.talk).firstOrNull ?? widget.step;
    final now = replies(s), total = live.turns < goal ? live.turns : goal, reached = live.turns >= goal || (live.done && !live.empty);
    // The way out never depends on the count: also after enough answers that were too short (or without connection).
    final enough = widget.step.turns + now >= goal, tired = (s.left ?? talk.left) <= 0 && !s.busy;
    return Column(children: [
      Expanded(
        child: ListView(padding: const EdgeInsets.fromLTRB(20, 8, 20, 16), children: [
          if (widget.step.topic.isNotEmpty) ...[
            Text(tr('Tema de hoy'), textAlign: TextAlign.center, style: const TextStyle(color: W.muted)),
            Text(tr(widget.step.topic), textAlign: TextAlign.center, style: W.display(22)),
            const SizedBox(height: 14),
          ],
          BrainySays(opener: _opener ?? talk.opener),
          const SizedBox(height: 4),
          Center(child: PetFigure(pet: pet, size: 150)),
          const SizedBox(height: 6),
          BrainyMic(pet: pet, opener: _opener),
        ]),
      ),
      Padding(
        padding: EdgeInsets.fromLTRB(20, 4, 20, 16 + MediaQuery.paddingOf(context).bottom),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Text(reached ? tr('¡Muy bien! Ya lo usaste.') : tr('Respuesta {0} de {1}', [total, goal]), key: const ValueKey('talk-turns'), textAlign: TextAlign.center, style: const TextStyle(color: W.muted, fontWeight: FontWeight.w700)),
          if (enough && !reached) Text(tr('Con frases de dos palabras o más.'), textAlign: TextAlign.center, style: const TextStyle(color: W.muted)),
          if (reached || enough || tired) ...[
            const SizedBox(height: 8),
            FilledButton(key: const ValueKey('talk-done'), onPressed: s.phase == BrainyPhase.listening ? null : () => widget.onDone(now), child: Text(tr('Seguir'))),
          ],
        ]),
      ),
    ]);
  }

  /// No Brainy (no internet, or its server is off): the class goes on without it.
  Widget _cannot(String text) => Padding(
        padding: EdgeInsets.fromLTRB(24, 0, 24, 20 + MediaQuery.paddingOf(context).bottom),
        child: Column(children: [
          Expanded(child: Center(child: Text(text, textAlign: TextAlign.center, style: const TextStyle(fontSize: 18, color: W.muted)))),
          OutlinedButton(onPressed: () => ref.invalidate(petProvider), child: Text(tr('Reintentar'))),
          const SizedBox(height: 8),
          FilledButton(onPressed: () => widget.onDone(0), child: Text(tr('Seguir sin hablar'))),
        ]),
      );
}
