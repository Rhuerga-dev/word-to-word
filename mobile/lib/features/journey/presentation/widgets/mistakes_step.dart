import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../../core/l10n/tr.dart';
import '../../../../core/theme/app_theme.dart';
import '../../../../core/widgets/async_view.dart';
import '../../../look/domain/entities/look.dart';
import '../../../look/presentation/screens/look_page.dart';
import '../../domain/usecases/closing_words.dart';
import '../providers/journey_session_providers.dart';

/// «Lo que fallaste»: the pictures and the sentences failed lately, with the usual screen.
class MistakesStep extends ConsumerWidget {
  const MistakesStep({super.key, required this.onDone});
  final void Function(StepResult) onDone;

  @override
  Widget build(BuildContext context, WidgetRef ref) => AsyncView<List<LookRound>>(
        value: ref.watch(toRepeatProvider),
        onRetry: () => ref.invalidate(toRepeatProvider),
        data: (rounds) => rounds.isEmpty ? _Nothing(onGo: () => onDone(const StepResult())) : _Rounds(rounds: rounds, onDone: onDone),
      );
}

class _Nothing extends StatelessWidget {
  const _Nothing({required this.onGo});
  final VoidCallback onGo;

  @override
  Widget build(BuildContext context) => Padding(
        padding: EdgeInsets.fromLTRB(24, 0, 24, 20 + MediaQuery.paddingOf(context).bottom),
        child: Column(children: [
          Expanded(child: Center(child: Text(tr('No tienes nada que repetir. ¡Bien!'), textAlign: TextAlign.center, style: W.display(24)))),
          FilledButton(onPressed: onGo, child: Text(tr('Seguir'))),
        ]),
      );
}

class _Rounds extends StatefulWidget {
  const _Rounds({required this.rounds, required this.onDone});
  final List<LookRound> rounds;
  final void Function(StepResult) onDone;

  @override
  State<_Rounds> createState() => _RoundsState();
}

class _RoundsState extends State<_Rounds> {
  final _turns = <LookTurn>[];
  int _at = 0;

  void _next(LookSummary round) {
    _turns.addAll(round.turns);
    if (_at + 1 >= widget.rounds.length) {
      widget.onDone(StepResult.ofRound(LookSummary(_turns)));
    } else {
      setState(() => _at++);
    }
  }

  @override
  Widget build(BuildContext context) => SafeArea(top: false, child: LookGame(key: ValueKey(_at), round: widget.rounds[_at], onDone: _next));
}
