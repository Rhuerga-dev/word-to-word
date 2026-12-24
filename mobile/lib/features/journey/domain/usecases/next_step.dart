import '../entities/journey.dart';

/// The next thing to do in «Empezar»: the first step in order that is not done, not empty and not already tried in this
/// sitting. (A step can be tried and still not be done for the server; it is never repeated in a loop.)
JourneyStep? nextStep(Journey journey, {Set<StepId> tried = const {}, Set<StepId>? only}) {
  for (final s in journey.steps) {
    if (tried.contains(s.id)) continue;
    if (only != null ? only.contains(s.id) : s.pending) return s;
  }
  return null;
}
