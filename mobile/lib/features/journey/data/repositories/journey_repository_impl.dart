import 'dart:async';

import '../../../../core/network/api_client.dart';
import '../../domain/entities/journey.dart';
import '../../domain/repositories/journey_repository.dart';
import '../models/journey_dto.dart';
import '../sources/journey_local_source.dart';
import '../sources/journey_remote_source.dart';

class JourneyRepositoryImpl implements JourneyRepository {
  JourneyRepositoryImpl(this._remote, this._local, {DateTime Function()? now}) : _now = now ?? DateTime.now;
  final JourneyRemoteSource _remote;
  final JourneyLocalSource _local;
  final DateTime Function() _now;

  String get _today => _now().toIso8601String().substring(0, 10);

  @override
  Future<JourneyAnswer?> saved() async {
    final kept = await _local.read();
    if (kept == null) return null;
    final (day, json) = kept;
    if (json == null) return const JourneyAnswer(null);
    final journey = JourneyDto.tryParse(json);
    return journey == null ? null : JourneyAnswer(day == _today ? journey : journey.onNewDay());
  }

  /// Only a 404 means «not for this account». Anything else that fails is thrown, so it cannot change the mode.
  @override
  Future<JourneyAnswer> fetch() async {
    final Object? json;
    try {
      json = await _remote.journey();
    } on ApiException catch (e) {
      if (e.status != 404) rethrow;
      unawaited(_local.write(_today, null));
      return const JourneyAnswer(null);
    }
    return JourneyAnswer(_keep(json));
  }

  @override
  Future<Journey> answerSuggestion(String id, {required bool accept}) async => _keep(await _remote.suggestion(id, accept));

  @override
  Future<StageTest> startTest() async => JourneyDto.test(await _remote.startTest());

  @override
  Future<StageTestResult> finishTest(String id) async => JourneyDto.testResult(await _remote.finishTest(id));

  /// Writing to disk is not waited for: it must not hold the screen.
  Journey _keep(Object? json) {
    final journey = JourneyDto.tryParse(json);
    if (journey == null) throw const FormatException('not a journey');
    unawaited(_local.write(_today, json));
    return journey;
  }
}
