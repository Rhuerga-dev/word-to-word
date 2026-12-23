import 'dart:typed_data';

import '../entities/look.dart';

/// What the game can ask for.
abstract interface class LookRepository {
  Future<LookRound> round();

  /// One spoken answer (WAV 16 kHz mono) with its times.
  Future<LookVerdict> answer(LookWord word, Uint8List wav, LookTiming timing);

  /// «No la sé».
  Future<LookVerdict> skip(LookWord word);
}
