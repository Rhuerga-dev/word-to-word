import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';
import 'package:word_to_word/core/network/api_client.dart';
import 'package:word_to_word/features/look/data/repositories/look_repository_impl.dart';
import 'package:word_to_word/features/look/data/sources/look_remote_source.dart';
import 'package:word_to_word/features/look/domain/entities/look.dart';

class _Api extends Api {
  final sent = <(String, Object?)>[];
  @override
  Future<dynamic> get(String path) async => {
        'words': [{'id': 7, 'word': 'car', 'translation': 'coche', 'picture': '🚗', 'photo': 'https://x.test/look/car.jpg?v=1', 'last_reaction_ms': 2100}, {'id': 8, 'word': 'sun', 'translation': 'sol', 'picture': '☀️', 'last_reaction_ms': null}],
        'avg_reaction_ms': null, 'seen': 1, 'total': 253, 'slow_ms': 3000,
      };
  @override
  Future<dynamic> post(String path, [Map<String, dynamic>? body]) async {
    sent.add((path, body));
    return {'result': 'skipped', 'feedback': 'Es «car».', 'score': null};
  }

  @override
  Future<dynamic> upload(String path, Uint8List wav, {Map<String, String> fields = const {}, void Function(double)? onProgress}) async {
    sent.add((path, fields));
    return {'result': 'right', 'heard': 'car', 'score': 88, 'feedback': '¡Bien!', 'xp_gained': 1};
  }
}

class _SentenceApi extends _Api {
  @override
  Future<dynamic> get(String path) async => {
        'sentences': [{'key': 'he-is-walking', 'text': 'He is walking.', 'translation': 'Él está caminando.', 'clip': 'https://x.test/c.webp?v=1', 'last_reaction_ms': 1900}],
        'avg_reaction_ms': 2000, 'slow_ms': 4000,
      };
  @override
  Future<dynamic> upload(String path, Uint8List wav, {Map<String, String> fields = const {}, void Function(double)? onProgress}) async {
    sent.add((path, fields));
    return {'result': 'almost', 'missing': 'is', 'feedback': 'Casi. Te faltó «is».', 'score': null, 'xp_gained': 0};
  }
}

void main() {
  test('sentences: the clip, the key in the address and what was missing', () async {
    final api = _SentenceApi(), repo = SentenceRepositoryImpl(LookRemoteSource(api));
    final r = await repo.round(), s = r.words.single;
    expect((r.kind, r.slowMs, s.word, s.photo, s.lastReactionMs), (LookKind.sentences, 4000, 'He is walking.', 'https://x.test/c.webp?v=1', 1900));
    final v = await repo.answer(s, Uint8List(4), const LookTiming(reactionMs: 1500, speakMs: 900));
    expect((v.result, v.missing), (LookResult.almost, 'is'));
    await repo.skip(s);
    expect(api.sent.map((x) => x.$1), ['/sentences/he-is-walking', '/sentences/he-is-walking']);
  });

  test('parses the round and sends the times only when they were measured', () async {
    final api = _Api(), repo = LookRepositoryImpl(LookRemoteSource(api));
    final r = await repo.round();
    expect((r.words.first.picture, r.words.first.lastReactionMs, r.words.last.lastReactionMs, r.avgReactionMs, r.total), ('🚗', 2100, null, null, 253));
    expect((r.words.first.photo, r.words.last.photo), ('https://x.test/look/car.jpg?v=1', null));
    final v = await repo.answer(r.words.first, Uint8List(4), const LookTiming(reactionMs: 1200, speakMs: 400));
    expect((v.result, v.score, v.xp), (LookResult.right, 88, 1));
    await repo.answer(r.words.first, Uint8List(4), const LookTiming());
    expect((await repo.skip(r.words.first)).result, LookResult.skipped);
    expect(api.sent.map((s) => '$s'), ['(/look/7, {reaction_ms: 1200, speak_ms: 400})', '(/look/7, {})', '(/look/7, {skipped: true})']);
  });
}
