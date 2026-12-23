import 'dart:typed_data';

import '../../domain/entities/look.dart';
import '../../domain/repositories/look_repository.dart';
import '../models/look_dto.dart';
import '../sources/look_remote_source.dart';

/// The answers need the server (it is the one that listens), so there is no offline copy.
class LookRepositoryImpl implements LookRepository {
  LookRepositoryImpl(this._remote);
  final LookRemoteSource _remote;

  @override
  Future<LookRound> round() async => LookDto.round(await _remote.round());

  @override
  Future<LookVerdict> answer(LookWord word, Uint8List wav, LookTiming timing) async =>
      LookDto.verdict(await _remote.answer('look/${word.id}', wav, reactionMs: timing.reactionMs, speakMs: timing.speakMs));

  @override
  Future<LookVerdict> skip(LookWord word) async => LookDto.verdict(await _remote.skip('look/${word.id}'));
}

/// The same game with clips and sentences («¿Qué está pasando?», path stage 3).
class SentenceRepositoryImpl implements LookRepository {
  SentenceRepositoryImpl(this._remote);
  final LookRemoteSource _remote;

  @override
  Future<LookRound> round() async => LookDto.sentences(await _remote.sentences());

  @override
  Future<LookVerdict> answer(LookWord word, Uint8List wav, LookTiming timing) async =>
      LookDto.verdict(await _remote.answer('sentences/${word.key}', wav, reactionMs: timing.reactionMs, speakMs: timing.speakMs));

  @override
  Future<LookVerdict> skip(LookWord word) async => LookDto.verdict(await _remote.skip('sentences/${word.key}'));
}
