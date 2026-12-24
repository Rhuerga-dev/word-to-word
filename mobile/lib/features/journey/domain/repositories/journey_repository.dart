import '../entities/journey.dart';

/// What can be asked about the path of the account that is signed in.
abstract interface class JourneyRepository {
  /// The last answer seen on this phone for this account; null = never asked. It never fails.
  Future<JourneyAnswer?> saved();

  /// Asks the server and remembers the answer. «Not for this account» is an answer too ([JourneyAnswer.enabled] false).
  /// Throws when there is no answer (no internet, server error): then nothing changes.
  Future<JourneyAnswer> fetch();

  Future<Journey> answerSuggestion(String id, {required bool accept});

  Future<StageTest> startTest();
  Future<StageTestResult> finishTest(String id);
}
