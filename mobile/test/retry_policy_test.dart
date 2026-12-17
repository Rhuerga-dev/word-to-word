// Riverpod 3 retries failed providers by default. W2W must not: offline must not loop,
// and only a real 401 means the session expired.
import 'package:fake_async/fake_async.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:word_to_word/core/network/api_client.dart';
import 'package:word_to_word/core/network/retry_policy.dart';

/// Counts how many times a failing provider is built in 10 minutes of fake time.
int buildsAfterFailure(Object error, {Duration? Function(int retryCount, Object error)? retry}) {
  var builds = 0;
  final provider = FutureProvider<int>((ref) async {
    builds++;
    throw error;
  });
  fakeAsync((async) {
    final container = ProviderContainer(retry: retry);
    container.listen(provider, (_, _) {});
    async.elapse(const Duration(minutes: 10));
    container.dispose();
  });
  return builds;
}

void main() {
  group('appRetry', () {
    test('a network error is not retried', () {
      expect(appRetry(0, ApiException('Sin conexión')), isNull);
    });

    test('a 401 is not retried', () {
      expect(appRetry(0, ApiException('Tu sesión expiró. Entra otra vez.', 401)), isNull);
    });

    test('other server errors and plain exceptions are not retried either', () {
      expect(appRetry(0, ApiException('Error', 500)), isNull);
      expect(appRetry(3, Exception('boom')), isNull);
    });
  });

  group('a failing provider', () {
    test('without the policy, Riverpod 3 would retry it (the reason for appRetry)', () {
      expect(buildsAfterFailure(ApiException('Sin conexión')), greaterThan(1));
    });

    test('with appRetry, a network error builds it only once', () {
      expect(buildsAfterFailure(ApiException('Sin conexión'), retry: appRetry), 1);
    });

    test('with appRetry, a 401 builds it only once', () {
      expect(buildsAfterFailure(ApiException('Tu sesión expiró. Entra otra vez.', 401), retry: appRetry), 1);
    });

    test('with appRetry, the provider ends in the error state with the original error', () {
      fakeAsync((async) {
        final container = ProviderContainer(retry: appRetry);
        final provider = FutureProvider<int>((ref) async => throw ApiException('Sin conexión'));
        container.listen(provider, (_, _) {});
        async.flushMicrotasks();
        final value = container.read(provider);
        expect(value.hasError, isTrue);
        expect(value.isLoading, isFalse); // not "loading while retrying"
        expect((value.error! as ApiException).isNetwork, isTrue);
        container.dispose();
      });
    });
  });
}
