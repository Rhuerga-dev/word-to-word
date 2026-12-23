import 'dart:math';
import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';
import 'package:word_to_word/core/services/audio_service.dart';
import 'package:word_to_word/features/look/domain/entities/look.dart';
import 'package:word_to_word/features/look/domain/usecases/find_speech.dart';

/// WAV 16 kHz mono: pieces of (milliseconds, loudness 0-1), a tone over light noise.
Uint8List wav(List<(int, double)> pieces, {double noise = .001, bool extraChunk = false}) {
  final r = Random(1), s = <int>[];
  for (final (ms, loud) in pieces) {
    for (var i = 0; i < ms * 16; i++) {
      s.add(((loud * sin(i * 2 * pi * 180 / 16000) + noise * (r.nextDouble() * 2 - 1)) * 32767).round());
    }
  }
  final head = BytesBuilder();
  void u32(int v) => head.add((ByteData(4)..setUint32(0, v, Endian.little)).buffer.asUint8List());
  void u16(int v) => head.add((ByteData(2)..setUint16(0, v, Endian.little)).buffer.asUint8List());
  head.add('RIFF'.codeUnits);
  u32(0);
  head.add('WAVEfmt '.codeUnits);
  u32(16);
  u16(1);
  u16(1);
  u32(16000);
  u32(32000);
  u16(2);
  u16(16);
  if (extraChunk) {
    head.add('FLLR'.codeUnits);   // iPhone pads the header with this
    u32(100);
    head.add(Uint8List(100));
  }
  head.add('data'.codeUnits);
  u32(s.length * 2);
  head.add(Int16List.fromList(s).buffer.asUint8List());
  return head.toBytes();
}

void main() {
  test('finds when the voice starts and ends', () {
    final s = findSpeech(wav([(1200, 0), (400, .3), (700, 0)]))!;
    expect(s.startMs, closeTo(1200, 20));
    expect(s.endMs, closeTo(1600, 20));
  });

  test('a longer WAV header does not move the times', () {
    expect(findSpeech(wav([(800, 0), (300, .3), (500, 0)], extraChunk: true))!.startMs, closeTo(800, 20));
  });

  test('a click is not a voice, and a pause inside the word does not cut it', () {
    final s = findSpeech(wav([(500, 0), (20, .5), (500, 0), (200, .3), (90, 0), (200, .3), (500, 0)]))!;
    expect(s.startMs, closeTo(1020, 20));
    expect(s.lengthMs, closeTo(490, 30));
  });

  test('what sounds before the picture is ignored', () {
    expect(findSpeech(wav([(200, 0), (200, .3), (900, 0), (300, .3), (400, 0)]), fromMs: 600)!.startMs, closeTo(1300, 20));
  });

  test('a noise that was already there when the picture came is not the answer', () {
    expect(findSpeech(wav([(900, .3), (900, 0), (300, .3), (400, 0)]), fromMs: 500)!.startMs, closeTo(1800, 20));
    expect(findSpeech(wav([(900, .3), (900, 0)]), fromMs: 500), isNull);
  });

  test('cuts the recording to the word, still a valid WAV', () {
    final cut = cutToSpeech(wav([(2000, 0), (400, .3), (3000, 0)], extraChunk: true), const SpeechSpan(2000, 2400));
    expect((cut.length - 44) ~/ 32, 1100);   // 300 + 400 + 400 ms
    expect(findSpeech(cut)!.startMs, closeTo(300, 20));
  });

  group('the mic does not close before you speak', () {
    bool run(List<double> readings) {
      final q = QuietStart(500);
      var heard = false;
      for (var i = 0; i < readings.length; i++) {
        heard = (q.add(readings[i], (i + 1) * 60) ?? false) || heard;
      }
      return heard;
    }

    final start = [-160.0, -160.0, for (var i = 0; i < 7; i++) -46.0];   // 23-dic: a room at -46 dB, first readings empty
    test('a noisy room or a knock is not a voice', () {
      expect(run([...start, for (var i = 0; i < 30; i++) i.isEven ? -46.0 : -40.0]), isFalse);
      expect(run([...start, -46, -15, -46, -46, -15, -46]), isFalse);
      expect(run([-20, -20, -20, -20, -46, -46, -46, -46, -46, -46, -46, -46, -46]), isFalse);   // noise before the picture
    });
    test('a word is', () => expect(run([...start, -46, -46, -25, -22, -28, -46]), isTrue));
  });

  test('silence, noise or a broken file give no time', () {
    expect(findSpeech(wav([(2000, 0)])), isNull);
    expect(findSpeech(wav([(2000, 0)], noise: .05)), isNull);
    expect(findSpeech(Uint8List(10)), isNull);
    expect(findSpeech(Uint8List(4000)), isNull);
  });

  test('the reaction counts from the picture; an impossible one is not kept', () {
    final t = LookTiming.from(const SpeechSpan(1700, 2100), pictureAtMs: 500);
    expect((t.reactionMs, t.speakMs), (1200, 400));
    expect(LookTiming.from(const SpeechSpan(560, 900), pictureAtMs: 500).reactionMs, isNull);
    expect(speedOf(1200), LookSpeed.instant);
    expect(speedOf(2500), LookSpeed.thinking);
    expect(speedOf(3100), LookSpeed.slow);
  });

  test('summary: the mean only counts right answers; failed ones come first to repeat', () {
    LookTurn turn(String w, LookResult r, int? ms) =>
        LookTurn(LookWord(id: 1, word: w, translation: '', picture: ''), LookVerdict(result: r, xp: r == LookResult.right ? 1 : 0), LookTiming(reactionMs: ms, speakMs: 300));
    final s = LookSummary([turn('car', LookResult.right, 1000), turn('bee', LookResult.right, 4000), turn('sun', LookResult.wrong, 500), turn('key', LookResult.right, null)]);
    expect((s.right, s.avgReactionMs, s.xp), (3, 2500, 3));
    expect(s.toRepeat().map((t) => t.word.word), ['sun', 'bee']);
  });
}
