import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../../core/network/api_client.dart';
import '../../../look/presentation/providers/look_providers.dart';
import '../../domain/entities/journey.dart';
import 'journey_providers.dart';

/// intro → opening → playing → grading → result. [StageTestState.error] = try the same thing again.
/// expired: it lasts 60 minutes. closed: the server had already finished it.
enum TestPhase { intro, opening, playing, grading, result, expired, closed }

class StageTestState {
  const StageTestState({this.phase = TestPhase.intro, this.test, this.result, this.error = ''});
  final TestPhase phase;
  final StageTest? test;
  final StageTestResult? result;
  final String error;
}

class StageTestController extends Notifier<StageTestState> {
  @override
  StageTestState build() => const StageTestState();

  Future<void> start() async {
    if (state.phase != TestPhase.intro) return;
    state = const StageTestState(phase: TestPhase.opening);
    try {
      final test = await ref.read(journeyRepositoryProvider).startTest();
      if (!ref.mounted) return;
      state = test.round.words.isEmpty ? const StageTestState() : StageTestState(phase: TestPhase.playing, test: test);
    } catch (e) {
      if (ref.mounted) state = StageTestState(error: '$e');
    }
  }

  /// All answered: the server decides. The answers are already there, so a failure here loses nothing.
  Future<void> finish() async {
    final test = state.test;
    if (test == null || state.phase == TestPhase.result) return;
    state = StageTestState(phase: TestPhase.grading, test: test);
    final journey = ref.read(journeyProvider.notifier);
    try {
      final result = await ref.read(journeyRepositoryProvider).finishTest(test.id);
      if (ref.mounted) state = StageTestState(phase: TestPhase.result, test: test, result: result);
      unawaited(journey.practised());
    } on ApiException catch (e) {
      if (!ref.mounted) return;
      e.status == 404 || e.status == 422 ? gone(e) : state = StageTestState(phase: TestPhase.grading, test: test, error: '$e');
    } catch (e) {
      if (ref.mounted) state = StageTestState(phase: TestPhase.grading, test: test, error: '$e');
    }
  }

  /// The server does not take this test any more: 404 = expired or unknown, 422 = already finished.
  void gone(ApiException e) {
    state = StageTestState(phase: e.status == 404 ? TestPhase.expired : TestPhase.closed);
    unawaited(ref.read(journeyProvider.notifier).practised());
  }

  void again() {
    state = const StageTestState();
    unawaited(start());
  }

  /// The first picture comes without another tap.
  void playFirst() {
    final round = state.test?.round;
    if (round != null && state.phase == TestPhase.playing) unawaited(ref.read(lookControllerProvider(round).notifier).play());
  }
}

final stageTestProvider = NotifierProvider.autoDispose<StageTestController, StageTestState>(StageTestController.new);
