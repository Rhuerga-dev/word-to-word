import 'dart:typed_data';

import '../../../../core/network/api_client.dart';

class LookRemoteSource {
  LookRemoteSource(this._api);
  final Api _api;

  /// [mistakes] = only what was failed lately.
  Future<Object?> round({bool mistakes = false}) async => _api.get(mistakes ? '/look?mistakes=1' : '/look');

  Future<Object?> sentences({bool mistakes = false}) async => _api.get(mistakes ? '/sentences?mistakes=1' : '/sentences');

  /// [path] = look/7 or sentences/he-is-walking. [test] = the stage test this answer belongs to.
  Future<Object?> answer(String path, Uint8List wav, {int? reactionMs, int? speakMs, String? test}) async => _api.upload('/$path', wav, fields: {
        if (reactionMs != null) 'reaction_ms': '$reactionMs',
        if (speakMs != null) 'speak_ms': '$speakMs',
        'test': ?test,
      });

  Future<Object?> skip(String path, {String? test}) async => _api.post('/$path', {'skipped': true, 'test': ?test});
}
