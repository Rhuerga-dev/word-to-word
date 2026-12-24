/// The 0-100 path: one stage at a time and four short steps a day. Pure Dart.
library;

import '../../../look/domain/entities/look.dart';

/// The steps of a day, always in this order.
enum StepId { images, sentences, talk, mistakes }

class JourneyStep {
  const JourneyStep({required this.id, required this.title, this.minutes = 0, this.done = false, this.empty = false, this.topic = '', this.goalTurns = 0, this.turns = 0, this.unavailable = false, this.count = 0, this.words, this.sentences});
  final StepId id;
  final String title;
  final int minutes;

  /// Worked out by the server from what was practised today.
  final bool done;

  /// Nothing to do today (for example, no mistakes).
  final bool empty;

  /// talk only: what to talk about, how many answers finish it and how many you gave today.
  final String topic;
  final int goalTurns, turns;

  /// talk only: Brainy cannot chat today (it is skipped, not failed).
  final bool unavailable;

  /// mistakes only: how many answers finish it, and how many are pending of each kind (null = not said).
  final int count;
  final int? words, sentences;

  bool get pending => !done && !empty;

  /// The same step on another day: nothing done yet.
  JourneyStep notStarted() => empty && !unavailable ? this : JourneyStep(id: id, title: title, minutes: minutes, topic: topic, goalTurns: goalTurns, count: count, words: words, sentences: sentences);
}

/// The test is open for the server when enough was said right, but without the chat with Brainy it cannot be passed.
class StageTestInfo {
  const StageTestInfo({this.unlocked = false, this.needs = const []});
  final bool unlocked;

  /// What is missing, in plain words.
  final List<String> needs;

  /// It makes sense to do it now.
  bool get ready => unlocked && needs.isEmpty;

  /// Only the chat is missing.
  bool get needsChat => unlocked && needs.isNotEmpty;
}

/// The stage you are in. [percent] is of the whole path, not of the stage.
class JourneyStage {
  const JourneyStage({required this.number, required this.title, this.from = 0, this.to = 0, this.level = '', this.example = '', this.percent = 0, this.practice = LookKind.words, this.test = const StageTestInfo()});
  final int number, from, to, percent;
  final String title, level, example;

  /// What the stage is about: naming pictures or saying sentences.
  final LookKind practice;
  final StageTestInfo test;

  StepId get mainStep => practice == LookKind.sentences ? StepId.sentences : StepId.images;
}

enum StageState { done, current, locked }

/// One line of the list of stages.
class StageRow {
  const StageRow({required this.number, required this.title, required this.state, this.to = 0, this.level = '', this.example = '', this.ready = true});
  final int number, to;
  final String title, level, example;
  final StageState state;

  /// false = it has no content yet.
  final bool ready;
}

enum SuggestionAction { images, sentences, mistakes, test, sounds }

/// One proposal at a time, always with its why. The student decides.
class JourneySuggestion {
  const JourneySuggestion({required this.id, required this.text, this.why = '', this.action, this.accepted = false});
  final String id, text, why;

  /// What it opens. Null = something this version does not know: it can only be put away.
  final SuggestionAction? action;
  final bool accepted;
}

enum DayStatus { fresh, halfway, done }

class Journey {
  const Journey({required this.stage, required this.stages, required this.steps, this.dayDone = false, this.suggestion});
  final JourneyStage stage;
  final List<StageRow> stages;
  final List<JourneyStep> steps;
  final bool dayDone;
  final JourneySuggestion? suggestion;

  /// Something to answer: an accepted suggestion is not shown again.
  JourneySuggestion? get openSuggestion => suggestion == null || suggestion!.accepted ? null : suggestion;

  DayStatus get status {
    if (dayDone || steps.every((s) => !s.pending)) return DayStatus.done;
    return steps.any((s) => !s.empty && (s.done || s.turns > 0)) ? DayStatus.halfway : DayStatus.fresh;
  }

  /// The saved copy of another day: the ticks of that day do not count today.
  Journey onNewDay() => Journey(stage: stage, stages: stages, steps: [for (final s in steps) s.notStarted()], suggestion: suggestion);
}

/// What the server (or the phone, without internet) says. [journey] null = this account has the usual 5 tabs.
class JourneyAnswer {
  const JourneyAnswer(this.journey, {this.offline = false});
  final Journey? journey;

  /// It comes from the copy saved on the phone because there is no connection.
  final bool offline;
  bool get enabled => journey != null;
}

/// A stage test just opened: its ten items are a normal round that carries the id of the test.
class StageTest {
  const StageTest({required this.id, required this.round, this.passRight = 8});
  final String id;
  final LookRound round;
  final int passRight;
}

/// The server's verdict: the app never decides whether you passed.
class StageTestResult {
  const StageTestResult({required this.passed, required this.right, required this.total, this.avgReactionMs, this.message = '', this.stage});
  final bool passed;
  final int right, total;
  final int? avgReactionMs;
  final String message;

  /// The stage you are in after the test.
  final JourneyStage? stage;
}
