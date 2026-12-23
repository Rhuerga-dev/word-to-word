import 'dart:typed_data';

import '../../../../core/network/api_client.dart';

class LookRemoteSource {
  LookRemoteSource(this._api);
  final Api _api;

  Future<Object?> round() async => _api.get('/look');

  Future<Object?> answer(int wordId, Uint8List wav, {int? reactionMs, int? speakMs}) async => _api.upload('/look/$wordId', wav, fields: {
        if (reactionMs != null) 'reaction_ms': '$reactionMs',
        if (speakMs != null) 'speak_ms': '$speakMs',
      });

  Future<Object?> skip(int wordId) async => _api.post('/look/$wordId', {'skipped': true});
}
