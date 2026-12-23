import 'dart:typed_data';

import '../../../../core/network/api_client.dart';

class LookRemoteSource {
  LookRemoteSource(this._api);
  final Api _api;

  Future<Object?> round() async => _api.get('/look');

  Future<Object?> sentences() async => _api.get('/sentences');

  /// [path] = look/7 or sentences/he-is-walking.
  Future<Object?> answer(String path, Uint8List wav, {int? reactionMs, int? speakMs}) async => _api.upload('/$path', wav, fields: {
        if (reactionMs != null) 'reaction_ms': '$reactionMs',
        if (speakMs != null) 'speak_ms': '$speakMs',
      });

  Future<Object?> skip(String path) async => _api.post('/$path', {'skipped': true});
}
