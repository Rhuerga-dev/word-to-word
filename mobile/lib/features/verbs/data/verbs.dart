import 'dart:typed_data';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../../../core/utils/json.dart';

/// One irregular verb (GET /api/verbs). [example] marks the past or participle between *asterisks*.
class IrregularVerb {
  const IrregularVerb({
    required this.base,
    required this.past,
    required this.participle,
    required this.meaning,
    required this.family,
    this.example = '',
    this.exampleEs = '',
    this.trap,
  });

  final String base, past, participle, meaning, example, exampleEs;
  final int family;

  /// A typical mistake, explained in Spanish (e.g. «bring» is not «brang»).
  final String? trap;

  factory IrregularVerb.fromJson(Map<String, dynamic> j) => IrregularVerb(
        base: asString(j['base']),
        past: asString(j['past']),
        participle: asString(j['participle']),
        meaning: asString(j['es']),
        family: asInt(j['family']),
        example: asString(j['example']),
        exampleEs: asString(j['example_es']),
        trap: asStringOrNull(j['trap']),
      );
}

/// A pattern family (1–8): name, pattern, trick and a dialogue line, with the verbs of its table.
class VerbFamily {
  const VerbFamily({required this.id, required this.name, required this.pattern, required this.trick, this.dialogueEn = '', this.dialogueEs = '', this.verbs = const []});

  final int id;
  final String name, pattern, trick, dialogueEn, dialogueEs;
  final List<IrregularVerb> verbs;

  factory VerbFamily.fromJson(Map<String, dynamic> j) {
    final d = asMap(j['dialogue']);
    return VerbFamily(
      id: asInt(j['id']),
      name: asString(j['name']),
      pattern: asString(j['pattern']),
      trick: asString(j['trick']),
      dialogueEn: asString(d['en']),
      dialogueEs: asString(d['es']),
      verbs: listOf(j['verbs'], IrregularVerb.fromJson),
    );
  }
}

class VerbsData {
  const VerbsData({required this.families, required this.practice, this.rounds = 10, this.spoken = false});

  final List<VerbFamily> families;

  /// Every verb for the game (also the ones that are not in a family table).
  final List<IrregularVerb> practice;
  final int rounds;

  /// The server can score a spoken answer (Azure or the local fallback).
  final bool spoken;

  VerbFamily? family(int id) => families.where((f) => f.id == id).firstOrNull;

  factory VerbsData.fromJson(Map<String, dynamic> j) => VerbsData(
        families: listOf(j['families'], VerbFamily.fromJson),
        practice: listOf(j['practice'], IrregularVerb.fromJson),
        rounds: asInt(j['rounds'], 10),
        spoken: asBool(j['spoken']),
      );
}

/// The server's verdict on one answer of the game.
class VerbAnswer {
  const VerbAnswer({required this.correct, required this.familyOk, required this.pastOk, required this.verb, this.score, this.xp = 0, this.reviewAdded = false});

  final bool correct, familyOk, pastOk, reviewAdded;
  final IrregularVerb verb;
  final int? score;
  final int xp;

  factory VerbAnswer.fromJson(Map<String, dynamic> j) => VerbAnswer(
        correct: asBool(j['correct']),
        familyOk: asBool(j['family_ok']),
        pastOk: asBool(j['past_ok']),
        verb: IrregularVerb.fromJson(asMap(j['verb'])),
        score: j['score'] == null ? null : asInt(j['score']),
        xp: asInt(j['xp_gained']),
        reviewAdded: asBool(j['review_added']),
      );
}

class VerbsRepository {
  VerbsRepository(this._api);
  final Api _api;

  Future<VerbsData> fetch() async => VerbsData.fromJson(asMap(await _api.get('/verbs')));

  /// Typed past.
  Future<VerbAnswer> answer(String verb, int family, String past) async =>
      VerbAnswer.fromJson(asMap(await _api.post('/verbs/answer', {'verb': verb, 'family': family, 'past': past})));

  /// Spoken past (WAV 16 kHz): the server scores it with the pronunciation pipeline.
  Future<VerbAnswer> answerSpoken(String verb, int family, Uint8List wav) async =>
      VerbAnswer.fromJson(asMap(await _api.upload('/verbs/answer', wav, fields: {'verb': verb, 'family': '$family'})));
}

final verbsRepositoryProvider = Provider<VerbsRepository>((ref) => VerbsRepository(ref.watch(apiProvider)));

final verbsProvider = FutureProvider.autoDispose<VerbsData>((ref) => ref.watch(verbsRepositoryProvider).fetch());
