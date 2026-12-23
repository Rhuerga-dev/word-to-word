import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// Downloads and decodes a photo into the image cache; false when it could not (the emoji is shown then).
typedef PhotoLoader = Future<bool> Function(String url);

final photoLoaderProvider = Provider<PhotoLoader>((ref) => loadPhoto);

/// Waits at most [limit]: a slow network must not block the game.
Future<bool> loadPhoto(String url, {Duration limit = const Duration(seconds: 5)}) {
  final done = Completer<bool>(), stream = NetworkImage(url).resolve(ImageConfiguration.empty);
  void finish(bool ok) => done.isCompleted ? null : done.complete(ok);
  final listener = ImageStreamListener((image, _) {
    image.dispose();
    finish(true);
  }, onError: (_, _) => finish(false));
  stream.addListener(listener);
  return done.future.timeout(limit, onTimeout: () => false).whenComplete(() => stream.removeListener(listener));
}
