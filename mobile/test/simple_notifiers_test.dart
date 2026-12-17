// The two old StateProviders are now Notifiers: same start value, same updates.
import 'dart:io';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:word_to_word/core/network/api_client.dart';
import 'package:word_to_word/core/storage/offline_cache.dart';
import 'package:word_to_word/features/pet/data/pet.dart';
import 'package:word_to_word/features/pet/presentation/pet_actions.dart';

/// An Api that always fails like a phone without internet.
class _NoNetwork extends Api {
  @override
  Future<dynamic> get(String path) async => throw ApiException('Sin conexión');
}

void main() {
  group('offlineProvider', () {
    test('starts online and follows set()', () {
      final c = ProviderContainer();
      addTearDown(c.dispose);
      expect(c.read(offlineProvider), isFalse);
      c.read(offlineProvider.notifier).set(true);
      expect(c.read(offlineProvider), isTrue);
      c.read(offlineProvider.notifier).set(false);
      expect(c.read(offlineProvider), isFalse);
    });

    test('the offline cache turns it on when it answers from the saved copy, and off when the server answers', () async {
      final dir = await Directory.systemTemp.createTemp('w2w_offline');
      addTearDown(() => dir.delete(recursive: true));
      final c = ProviderContainer(overrides: [
        apiProvider.overrideWithValue(_NoNetwork()),
        offlineCacheProvider.overrideWith(
          (ref) => OfflineCache(ref.watch(apiProvider), dir: () async => dir, onOffline: (v) => ref.read(offlineProvider.notifier).set(v)),
        ),
      ]);
      addTearDown(c.dispose);
      final cache = c.read(offlineCacheProvider);

      await cache.write('today', {'n': 1});
      final saved = await cache.fetch('today', () => c.read(apiProvider).get('/today'), (json, fromCache) => fromCache);
      expect(saved, isTrue);
      expect(c.read(offlineProvider), isTrue);

      final live = await cache.fetch('today', () async => {'n': 2}, (json, fromCache) => fromCache);
      expect(live, isFalse);
      expect(c.read(offlineProvider), isFalse);
    });
  });

  group('petThanksProvider', () {
    test('starts empty, remembers the last care action and can be cleared', () {
      final c = ProviderContainer();
      addTearDown(c.dispose);
      expect(c.read(petThanksProvider), isNull);
      c.read(petThanksProvider.notifier).set(PetAction.feed);
      expect(c.read(petThanksProvider), PetAction.feed);
      c.read(petThanksProvider.notifier).set(null);
      expect(c.read(petThanksProvider), isNull);
    });
  });
}
