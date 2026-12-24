import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../../core/network/api_client.dart';
import '../../../../core/storage/offline_cache.dart';
import '../../../auth/presentation/auth_controller.dart';
import '../../../practice/presentation/practice_providers.dart';
import '../../../progress/presentation/progress_providers.dart';
import '../../../today/presentation/today_providers.dart';
import '../../data/repositories/journey_repository_impl.dart';
import '../../data/sources/journey_local_source.dart';
import '../../data/sources/journey_remote_source.dart';
import '../../domain/entities/journey.dart';
import '../../domain/repositories/journey_repository.dart';

/// The account signed in (null = nobody). Everything about the path hangs from it.
final journeyAccountProvider = Provider<int?>((ref) => ref.watch(authControllerProvider.select((a) => a.value?.id)));

final journeyRepositoryProvider = Provider<JourneyRepository>((ref) => JourneyRepositoryImpl(
      JourneyRemoteSource(ref.watch(apiProvider)),
      JourneyLocalSource(ref.watch(offlineCacheProvider), ref.watch(journeyAccountProvider) ?? 0),
    ));

/// The path of the student, and with it which app is shown: 3 tabs or the usual 5.
///
/// - It opens with the last answer saved on the phone and asks the server behind.
/// - First time on this phone: it waits for the server, but not for long ([firstWait]); without an answer, the 5 tabs.
/// - Only a real answer changes the mode. No internet or a server error leave everything as it was.
class JourneyController extends AsyncNotifier<JourneyAnswer> {
  static const firstWait = Duration(seconds: 8);

  /// The current build. A late answer of another account belongs to an older one and is dropped.
  Object _turn = Object();

  @override
  Future<JourneyAnswer> build() async {
    final turn = _turn = Object();
    ref.onDispose(() => _turn = Object());
    if (ref.watch(journeyAccountProvider) == null) return const JourneyAnswer(null);
    final repo = ref.watch(journeyRepositoryProvider);
    final kept = await repo.saved();
    if (kept != null) {
      Timer.run(() {
        if (identical(turn, _turn)) unawaited(refresh());
      });
      return kept;
    }
    try {
      return await repo.fetch().timeout(firstWait);
    } catch (_) {
      return const JourneyAnswer(null);
    }
  }

  /// Asks again without showing any loader. Returns what is on screen afterwards.
  Future<Journey?> refresh() async {
    final turn = _turn;
    try {
      final answer = await ref.read(journeyRepositoryProvider).fetch();
      if (identical(turn, _turn)) _show(answer);
    } on ApiException catch (e) {
      final now = identical(turn, _turn) ? state.value : null;
      if (e.isNetwork && now != null && now.enabled) _show(JourneyAnswer(now.journey, offline: true));
    } catch (_) {}
    return identical(turn, _turn) ? state.value?.journey : null;
  }

  /// Something was practised: the path, and what the other screens show, may have changed.
  Future<void> practised() async {
    if (!ref.mounted) return;
    ref
      ..invalidate(todayProvider)
      ..invalidate(practiceProvider)
      ..invalidate(progressProvider);
    await refresh();
  }

  /// Throws when it could not be sent: the card stays and says so.
  Future<void> answerSuggestion(String id, {required bool accept}) async {
    final turn = _turn;
    final journey = await ref.read(journeyRepositoryProvider).answerSuggestion(id, accept: accept);
    if (identical(turn, _turn)) _show(JourneyAnswer(journey));
  }

  void _show(JourneyAnswer answer) {
    state = AsyncData(answer);
    if (answer.enabled) ref.read(offlineProvider.notifier).set(answer.offline);
  }
}

final journeyProvider = AsyncNotifierProvider<JourneyController, JourneyAnswer>(JourneyController.new);

/// Which app to show: true = 3 tabs, false = the usual 5, null = not known yet (a moment, when the app opens).
/// While an account change is loading, the answer of the previous one does not count.
final journeyModeProvider = Provider<bool?>((ref) => ref.watch(journeyProvider.select((j) => j.isLoading ? null : (j.value?.enabled ?? false))));
