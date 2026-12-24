import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/mic_button.dart';
import '../../../core/widgets/w2w_loader.dart';
import '../data/pet.dart';
import 'brainy_talk_controller.dart';
import 'pet_actions.dart';
import 'pet_care_panel.dart';
import 'pet_figure.dart';
import 'pet_texts.dart';

/// The one Brainy screen block (used by «Modo Brainy» and by Brainy's page): Brainy big with what it says,
/// the mic and the chat underneath, its hearts and one secondary link to its exercises.
/// With an older server (no `talk`), Brainy keeps its usual bubble and there is no mic.
class BrainyRoom extends ConsumerWidget {
  const BrainyRoom({super.key, required this.pet, this.size = 220, this.onExercises});
  final PetState pet;
  final double size;

  /// For tests: what the exercises link does. By default, [runPetCare] with what Brainy needs most.
  final Future<void> Function(PetAction action)? onExercises;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final care = pet.care!;
    final talk = pet.talk;
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      if (talk == null)
        Center(child: PetWithBubble(pet: pet, size: size))
      else ...[
        BrainySays(opener: talk.opener),
        const SizedBox(height: 4),
        Center(child: PetFigure(pet: pet, size: size)),
        const SizedBox(height: 6),
        BrainyMic(pet: pet),
      ],
      const SizedBox(height: 12),
      PetNeedsCard(care: care),
      const SizedBox(height: 4),
      _ExercisesLink(care: care, onExercises: onExercises),
    ]);
  }
}

/// What Brainy says: its opening line, then its last reply. A loader while it thinks.
class BrainySays extends ConsumerWidget {
  const BrainySays({super.key, required this.opener});
  final String opener;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final s = ref.watch(brainyTalkProvider);
    final thinking = s.phase == BrainyPhase.thinking;
    return Center(
      child: Container(
        key: const ValueKey('brainy-says'),
        constraints: const BoxConstraints(maxWidth: 440, minHeight: 44),
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: const BorderRadius.only(topLeft: Radius.circular(16), topRight: Radius.circular(16), bottomRight: Radius.circular(16), bottomLeft: Radius.circular(4)),
          border: Border.all(color: W.line),
        ),
        child: thinking
            ? Semantics(label: tr('Brainy está pensando…'), child: const W2WLoader.small())
            : Text(s.lastReply ?? opener, textAlign: TextAlign.center, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15, height: 1.35)),
      ),
    );
  }
}

/// The mic, a short status line and the chat (the student's lines with their gentle correction).
class BrainyMic extends ConsumerWidget {
  const BrainyMic({super.key, required this.pet, this.opener});
  final PetState pet;

  /// Brainy's first line when it is not its usual one.
  final String? opener;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final s = ref.watch(brainyTalkProvider);
    final left = s.left ?? pet.talk?.left ?? 0;
    final tired = left <= 0 && !s.busy;
    final status = switch (s.phase) {
      BrainyPhase.starting => tr('Preparando…'),
      BrainyPhase.listening => tr('Te escucho… toca otra vez para terminar'),
      BrainyPhase.checking => tr('Entendiendo lo que dijiste…'),
      BrainyPhase.thinking => tr('Brainy está pensando…'),
      BrainyPhase.speaking => tr('Brainy está hablando…'),
      BrainyPhase.idle => tired ? tr('Brainy está cansado, vuelve mañana.') : (s.status.isNotEmpty ? s.status : tr('Toca el micro y háblale en inglés.')),
    };
    final canTap = !tired && (s.phase == BrainyPhase.idle || s.phase == BrainyPhase.listening);
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Opacity(
        opacity: canTap ? 1 : 0.5,
        child: MicButton(
          key: const ValueKey('brainy-mic'),
          recording: s.phase == BrainyPhase.listening,
          onPressed: canTap ? () => ref.read(brainyTalkProvider.notifier).tap(pet, opener: opener) : null,
        ),
      ),
      const SizedBox(height: 8),
      Text(status, key: const ValueKey('brainy-status'), textAlign: TextAlign.center, style: const TextStyle(color: W.muted)),
      for (final m in s.messages) ...[const SizedBox(height: 8), _ChatLine(m: m)],
    ]);
  }
}

class _ChatLine extends StatelessWidget {
  const _ChatLine({required this.m});
  final BrainyMsg m;

  @override
  Widget build(BuildContext context) {
    return Align(
      alignment: m.me ? Alignment.centerRight : Alignment.centerLeft,
      child: Container(
        constraints: const BoxConstraints(maxWidth: 360),
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
        decoration: BoxDecoration(
          color: m.me ? const Color(0xFFEEF3FF) : Colors.white,
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: W.line),
        ),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(m.text),
          if (m.feedback != null) ...[const SizedBox(height: 3), Text(m.feedback!, style: const TextStyle(color: W.muted, fontSize: 13))],
          for (final (said, correct) in m.fixes)
            Padding(
              padding: const EdgeInsets.only(top: 3),
              child: Text.rich(TextSpan(style: const TextStyle(color: W.muted, fontSize: 13), children: [
                TextSpan(text: '$said → '),
                TextSpan(text: correct, style: const TextStyle(fontWeight: FontWeight.w700, color: W.good)),
              ])),
            ),
        ]),
      ),
    );
  }
}

/// One secondary link instead of the four care buttons: opens the exercise Brainy needs most now.
class _ExercisesLink extends ConsumerStatefulWidget {
  const _ExercisesLink({required this.care, this.onExercises});
  final PetCare care;
  final Future<void> Function(PetAction action)? onExercises;

  @override
  ConsumerState<_ExercisesLink> createState() => _ExercisesLinkState();
}

class _ExercisesLinkState extends ConsumerState<_ExercisesLink> {
  bool _busy = false;

  Future<void> _go() async {
    if (_busy) return;
    setState(() => _busy = true);
    final action = petNeededAction(widget.care);
    try {
      await (widget.onExercises?.call(action) ?? runPetCare(context, ref, action));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => TextButton(
        key: const ValueKey('pet-exercises'),
        onPressed: _busy ? null : _go,
        child: Text(tr('Ejercicios para Brainy')),
      );
}
