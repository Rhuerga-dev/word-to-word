import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../path/presentation/path_providers.dart';
import '../../practice/presentation/practice_providers.dart';
import '../../progress/presentation/progress_providers.dart';
import '../../today/presentation/today_providers.dart';
import '../data/session_plan.dart';
import '../data/session_repository.dart';
import 'exercises/exercise_outcome.dart';
import '../../../core/services/airpods_service.dart';

/// Avance de una sesión.
class SessionState {
  const SessionState({this.index = 0, this.xp = 0, this.right = 0, this.graded = 0, this.ending = false, this.result});
  final int index, xp, right, graded;
  final bool ending;

  /// El resumen del servidor (solo la sesión de Hoy); null mientras se pide.
  final SessionResult? result;

  SessionState copyWith({int? index, int? xp, int? right, int? graded, bool? ending, SessionResult? result}) => SessionState(
        index: index ?? this.index,
        xp: xp ?? this.xp,
        right: right ?? this.right,
        graded: graded ?? this.graded,
        ending: ending ?? this.ending,
        result: result ?? this.result,
      );
}

class SessionController extends Notifier<SessionState> {
  SessionController(this.arg);

  /// The family argument this controller was created for.
  final SessionPlan arg;
  final started = DateTime.now();

  SessionPlan get plan => arg;
  SessionStep get step => plan.steps[state.index];
  double get progress => state.ending ? 1 : state.index / plan.steps.length;
  int get minutes => DateTime.now().difference(started).inMinutes;

  @override
  SessionState build() {
    // AirPods (Android, si lo activaste): que no se quite la cancelación de ruido cada vez que hablas.
    final airpods = ref.read(airPodsProvider.notifier);
    airpods.sessionStarted();
    ref.onDispose(airpods.sessionEnded);
    return const SessionState();
  }

  /// Un ejercicio terminó (con el dedo o por voz): se suman sus puntos y se pasa al siguiente.
  void done(ExerciseOutcome o) {
    state = state.copyWith(
      xp: state.xp + o.xp,
      graded: state.graded + (o.graded ? 1 : 0),
      right: state.right + (o.graded && o.ok ? 1 : 0),
    );
    next();
  }

  void next() {
    if (state.index + 1 >= plan.steps.length) {
      finish();
    } else {
      state = state.copyWith(index: state.index + 1);
    }
  }

  Future<void> finish() async {
    state = state.copyWith(ending: true);
    // Riverpod 3 forbids using ref after dispose: if the student closes the session while the
    // server answers, stay alive until the end so the tabs below are still refreshed (as before).
    final alive = ref.keepAlive();
    try {
      var result = const SessionResult();
      if (plan.daily) {
        try {
          result = await ref.read(sessionRepositoryProvider).complete();
        } catch (_) {}
      }
      state = state.copyWith(result: result);
      // Lo que se ve en las pestañas cambió: que se vuelva a pedir.
      ref
        ..invalidate(todayProvider)
        ..invalidate(pathProvider)
        ..invalidate(practiceProvider)
        ..invalidate(progressProvider);
    } finally {
      alive.close();
    }
  }
}

final sessionControllerProvider =
    NotifierProvider.autoDispose.family<SessionController, SessionState, SessionPlan>(SessionController.new);
