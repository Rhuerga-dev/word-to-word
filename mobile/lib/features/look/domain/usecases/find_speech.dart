import 'dart:math';
import 'dart:typed_data';

import '../entities/look.dart';

/// Finds the voice in a WAV (16-bit mono) by its loudness in 10 ms steps, much finer than the recorder's live meter.
/// The noise level comes from the quietest part; a sound must last [minMs] to count (a click or a tap does not).
/// Null when there is no voice. Pure: only bytes in, times out.
SpeechSpan? findSpeech(Uint8List wav, {int minMs = 60, int fromMs = 0}) {
  final (data, rate) = _pcm(wav);
  if (data == null || rate <= 0) return null;
  final step = rate ~/ 100, n = data.lengthInBytes ~/ 2 ~/ step;
  if (n < 5) return null;
  final db = List<double>.generate(n, (i) {
    var sum = 0.0;
    for (var k = 0; k < step; k++) {
      final v = data.getInt16((i * step + k) * 2, Endian.little) / 32768;
      sum += v * v;
    }
    return 10 * log(sum / step + 1e-10) / ln10;
  });
  final first = min(fromMs ~/ 10, n), sorted = [...db]..sort();
  final floor = sorted[n ~/ 10], peak = db.skip(first).fold(-100.0, max);
  // Voice = well above the noise, and not much below the loudest part (so breath and echo stay out).
  final limit = max(floor + 10, peak - 32);
  if (peak < floor + 12 || peak < -55) return null;

  int? start, end;
  var i = first;
  while (i < n) {
    if (db[i] < limit) {
      i++;
      continue;
    }
    var j = i;
    while (j < n && db[j] >= limit) {
      j++;
    }
    if ((j - i) * 10 >= minMs) {
      start ??= i;
      end = j;
    }
    i = j;
  }
  return start == null ? null : SpeechSpan(start * 10, end! * 10);
}

/// The samples and the sample rate, walking the WAV chunks (the header is not always 44 bytes on iPhone).
(ByteData?, int) _pcm(Uint8List wav) {
  if (wav.length < 44) return (null, 0);
  final b = ByteData.sublistView(wav);
  var rate = 0, at = 12;
  while (at + 8 <= wav.length) {
    final id = String.fromCharCodes(wav, at, at + 4), size = b.getUint32(at + 4, Endian.little), body = at + 8;
    if (id == 'fmt ' && body + 16 <= wav.length) {
      if (b.getUint16(body + 2, Endian.little) != 1 || b.getUint16(body + 14, Endian.little) != 16) return (null, 0);
      rate = b.getUint32(body + 4, Endian.little);
    }
    if (id == 'data') return (ByteData.sublistView(wav, body, min(wav.length, size == 0 ? wav.length : body + size)), rate);
    at = body + size + (size & 1);
  }
  return (null, 0);
}
