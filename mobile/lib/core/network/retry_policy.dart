import 'api_client.dart';

/// Retry policy for every provider of the app (passed to `ProviderScope(retry: ...)`).
///
/// Riverpod 3 retries a failed provider on its own (up to 10 times, with growing waits).
/// W2W does not want that:
/// - a network error (no internet, timeout) must show the saved copy at once, never loop;
/// - a 401 is the only real "session expired": it must reach the login flow at once;
/// - any other failure (4xx, 5xx) is not retried either: several endpoints call the paid AI,
///   and each screen already offers its own "Reintentar" button.
///
/// So it always answers "do not retry" (null), which is how Riverpod 2 behaved.
Duration? appRetry(int retryCount, Object error) {
  if (error is ApiException && (error.isNetwork || error.status == 401)) return null;
  return null;
}
