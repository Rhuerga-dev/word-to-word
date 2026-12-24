import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../../core/l10n/tr.dart';
import '../../../../core/network/api_client.dart';
import '../../../../core/routing/routes.dart';
import '../../../../core/theme/app_theme.dart';
import '../../../session/data/session_plan.dart';
import '../../domain/entities/journey.dart';
import '../providers/journey_providers.dart';

/// One proposal with its why. The student decides.
class SuggestionCard extends ConsumerStatefulWidget {
  const SuggestionCard({super.key, required this.suggestion});
  final JourneySuggestion suggestion;

  @override
  ConsumerState<SuggestionCard> createState() => _SuggestionCardState();
}

class _SuggestionCardState extends ConsumerState<SuggestionCard> {
  bool _busy = false;
  String _msg = '';

  Future<void> _answer(bool accept) async {
    final router = GoRouter.of(context);
    setState(() {
      _busy = true;
      _msg = '';
    });
    try {
      await ref.read(journeyProvider.notifier).answerSuggestion(widget.suggestion.id, accept: accept);
      if (accept) _open(router, widget.suggestion);
    } catch (e) {
      _msg = e is ApiException && e.isNetwork ? tr('Para esto hace falta internet.') : '$e';
    }
    if (mounted) setState(() => _busy = false);
  }

  void _open(GoRouter router, JourneySuggestion s) {
    switch (s.action) {
      case SuggestionAction.images:
        router.push(Routes.journeySession, extra: StepId.images);
      case SuggestionAction.sentences:
        router.push(Routes.journeySession, extra: StepId.sentences);
      case SuggestionAction.mistakes:
        router.push(Routes.journeySession, extra: StepId.mistakes);
      case SuggestionAction.test:
        router.push(Routes.stageTest);
      case SuggestionAction.sounds:
        // The id names the sound («sound-θ»); one without exercises gets the sound of the day.
        final sound = soundKey(s.id.split('-').last) ?? defaultSound();
        router.push(Routes.session, extra: SessionPlan.sound(sound, title: tr('Sonido')));
      case null:
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = widget.suggestion;
    return Container(
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 10),
      decoration: BoxDecoration(color: W.card, borderRadius: BorderRadius.circular(16), border: Border.all(color: W.line)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Text(trKnown(s.text), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
        if (s.why.isNotEmpty) ...[const SizedBox(height: 2), Text(trKnown(s.why), style: const TextStyle(color: W.muted))],
        const SizedBox(height: 8),
        // Wrap: with a large system text the two choices go one under the other.
        Wrap(spacing: 8, runSpacing: 4, children: [
          if (s.action != null) OutlinedButton(onPressed: _busy ? null : () => _answer(true), child: Text(tr('Sí, hagámoslo'))),
          TextButton(style: TextButton.styleFrom(minimumSize: const Size(48, 48)), onPressed: _busy ? null : () => _answer(false), child: Text(tr('Ahora no'))),
        ]),
        if (_msg.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 4), child: Text(_msg, style: const TextStyle(color: W.warn))),
      ]),
    );
  }
}
