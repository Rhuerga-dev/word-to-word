import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../look/domain/entities/look.dart';
import '../../../look/presentation/providers/look_providers.dart';
import '../../domain/entities/journey.dart';
import '../../domain/usecases/closing_words.dart';
import '../../domain/usecases/next_step.dart';
import 'journey_providers.dart';

/// step: doing it · saving: telling the server and asking what is left · handover: «Bien. Ahora, frases» · end
enum SittingPhase { step, saving, handover, end }

class SittingState {
  const SittingState({this.phase = SittingPhase.step, this.step, this.results = const {}});
  final SittingPhase phase;

  /// The step on screen, or the one that comes next (handover).
  final JourneyStep? step;
  final Map<StepId, StepResult> results;

  SittingState copyWith({SittingPhase? phase, JourneyStep? step, Map<StepId, StepResult>? results}) =>
      SittingState(phase: phase ?? this.phase, step: step ?? this.step, results: results ?? this.results);
}

/// One sitting of «Empezar»: the steps that are left today, in order. [only] = just those, done or not («Otra ronda»,
/// a suggestion). What is done is kept by the server, so leaving in the middle loses nothing.
class SittingController extends Notifier<SittingState> {
  SittingController(this.only);
  final StepId? only;

  static const handoverTime = Duration(milliseconds: 2200), saveLimit = Duration(seconds: 4);
  Timer? _timer;

  Set<StepId>? get _only => only == null ? null : {only!};

  @override
  SittingState build() {
    final journey = ref.read(journeyProvider.notifier);
    ref.onDispose(() {
      _timer?.cancel();
      // Also when leaving in the middle: what was answered already counts.
      Future.microtask(journey.practised);
    });
    final now = ref.read(journeyProvider).value?.journey;
    final first = now == null ? null : nextStep(now, only: _only);
    return first == null ? const SittingState(phase: SittingPhase.end) : SittingState(step: first);
  }

  /// The step on screen ended.
  Future<void> stepDone(StepResult result) async {
    final step = state.step;
    if (state.phase != SittingPhase.step || step == null) return;
    final results = {...state.results, step.id: result};
    state = state.copyWith(phase: SittingPhase.saving, results: results);
    final journey = ref.read(journeyProvider.notifier);
    Journey? now;
    try {
      now = await journey.refresh().timeout(saveLimit);
    } catch (_) {}
    if (!ref.mounted) return;
    now ??= ref.read(journeyProvider).value?.journey;
    final next = now == null ? null : nextStep(now, tried: results.keys.toSet(), only: _only);
    if (next == null) {
      state = state.copyWith(phase: SittingPhase.end);
      return;
    }
    state = state.copyWith(phase: SittingPhase.handover, step: next);
    _timer = Timer(handoverTime, go);
  }

  /// From the handover to the step (by itself, or with the button).
  void go() {
    _timer?.cancel();
    if (state.phase == SittingPhase.handover) state = state.copyWith(phase: SittingPhase.step);
  }
}

final sittingProvider = NotifierProvider.autoDispose.family<SittingController, SittingState, StepId?>(SittingController.new);

/// «Lo que fallaste»: the server keeps pictures and sentences apart, so it can be two short rounds, one after the other.
/// Together they are as many items as the server asks for ([JourneyStep.count]): it is a minute.
final toRepeatProvider = FutureProvider.autoDispose<List<LookRound>>((ref) async {
  const most = 5;
  final journey = ref.read(journeyProvider).value?.journey, step = journey?.steps.where((s) => s.id == StepId.mistakes).firstOrNull;
  final main = journey?.stage.practice ?? LookKind.words;
  final sources = [for (final kind in {main, ...LookKind.values}) (kind, ref.watch(lookMistakesRepositoryProvider(kind)))];
  var left = step == null || step.count <= 0 ? most : step.count;
  final rounds = <LookRound>[];
  for (final (kind, repo) in sources) {
    if (left <= 0) break;
    if ((kind == LookKind.words ? step?.words : step?.sentences) == 0) continue;
    final round = await repo.round();
    final words = round.words.take(left).toList();
    if (words.isEmpty) continue;
    left -= words.length;
    rounds.add(LookRound(kind: round.kind, words: words, avgReactionMs: round.avgReactionMs, slowMs: round.slowMs));
  }
  return rounds;
});
