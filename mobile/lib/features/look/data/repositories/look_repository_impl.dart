import 'dart:typed_data';

import '../../domain/entities/look.dart';
import '../../domain/repositories/look_repository.dart';
import '../models/look_dto.dart';
import '../sources/look_remote_source.dart';

/// The answers need the server (it is the one that listens), so there is no offline copy.
class LookRepositoryImpl implements LookRepository {
  LookRepositoryImpl(this._remote, {this.mistakes = false, this.testId});
  final LookRemoteSource _remote;

  /// Only what was failed lately.
  final bool mistakes;

  /// The answers count for this stage test.
  final String? testId;

  @override
  Future<LookRound> round() async => LookDto.round(await _remote.round(mistakes: mistakes));

  @override
  Future<LookVerdict> answer(LookWord word, Uint8List wav, LookTiming timing) async =>
      LookDto.verdict(await _remote.answer('look/${word.id}', wav, reactionMs: timing.reactionMs, speakMs: timing.speakMs, test: testId));

  @override
  Future<LookVerdict> skip(LookWord word) async => LookDto.verdict(await _remote.skip('look/${word.id}', test: testId));
}

/// The same game with clips and sentences («¿Qué está pasando?», path stage 3).
class SentenceRepositoryImpl implements LookRepository {
  SentenceRepositoryImpl(this._remote, {this.mistakes = false, this.testId});
  final LookRemoteSource _remote;

  /// Only what was failed lately.
  final bool mistakes;

  /// The answers count for this stage test.
  final String? testId;

  @override
  Future<LookRound> round() async => LookDto.sentences(await _remote.sentences(mistakes: mistakes));

  @override
  Future<LookVerdict> answer(LookWord word, Uint8List wav, LookTiming timing) async =>
      LookDto.verdict(await _remote.answer('sentences/${word.key}', wav, reactionMs: timing.reactionMs, speakMs: timing.speakMs, test: testId));

  @override
  Future<LookVerdict> skip(LookWord word) async => LookDto.verdict(await _remote.skip('sentences/${word.key}', test: testId));
}
