import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../../core/l10n/tr.dart';
import '../../../../core/network/api_client.dart';
import '../../../../core/services/audio_service.dart';
import '../../data/repositories/look_repository_impl.dart';
import '../../data/sources/look_remote_source.dart';
import '../../domain/entities/look.dart';
import '../../domain/repositories/look_repository.dart';
import '../../domain/usecases/find_speech.dart';
import 'photo_loader.dart';

final lookRepositoryProvider = Provider<LookRepository>((ref) => LookRepositoryImpl(LookRemoteSource(ref.watch(apiProvider))));

final lookRoundProvider = FutureProvider.autoDispose<LookRound>((ref) => ref.watch(lookRepositoryProvider).round());

/// Whether to offer the game: the server answers 404 when it is off for this account or course.
final lookAvailableProvider = FutureProvider<bool>((ref) async {
  try {
    return (await ref.watch(lookRepositoryProvider).round()).words.isNotEmpty;
  } catch (_) {
    return false;
  }
});

/// ready → (tap) getReady → listening (picture on screen) → checking → result → next… → done
enum LookPhase { ready, getReady, listening, checking, result, done }

class LookState {
  const LookState({this.phase = LookPhase.ready, this.index = 0, this.turns = const [], this.message = '', this.photos = const {}});
  final LookPhase phase;
  final int index;
  final List<LookTurn> turns;
  final String message;

  /// Words whose photo is ready to be shown at once; the others show their emoji.
  final Set<int> photos;

  LookTurn? get last => turns.lastOrNull;

  LookState copyWith({LookPhase? phase, int? index, List<LookTurn>? turns, String? message, Set<int>? photos}) =>
      LookState(phase: phase ?? this.phase, index: index ?? this.index, turns: turns ?? this.turns, message: message ?? this.message, photos: photos ?? this.photos);
}

class LookController extends Notifier<LookState> {
  LookController(this.round);
  final LookRound round;

  /// The mic opens first and the picture comes after this pause: it gives the noise level of the room, and the
  /// recorder's start-up time is not counted as yours.
  static const pause = Duration(milliseconds: 500);
  static const _maxAnswerMs = 7000;

  var _alive = true, _skipping = false;
  late final AppAudio _audio;

  LookWord get word => round.words[state.index];

  @override
  LookState build() {
    _audio = ref.read(audioProvider);
    ref.onDispose(() {
      _alive = false;
      _audio.stopRecording();
      _audio.stopVoice();
    });
    // The whole round starts downloading now, so that later pictures are already here.
    for (final w in round.words) {
      _photo(w);
    }
    return const LookState();
  }

  final _loading = <int, Future<bool>>{};

  Future<bool> _photo(LookWord w) => _loading[w.id] ??= w.photo == null ? Future.value(false) : ref.read(photoLoaderProvider)(w.photo!);

  /// Opens the mic, shows the picture, waits for the word and sends it with its times.
  Future<void> play() async {
    if (state.phase != LookPhase.ready) return;
    state = state.copyWith(phase: LookPhase.getReady, message: '');
    _skipping = false;
    final clock = Stopwatch();
    int? shownAt;
    try {
      // The photo is in memory BEFORE the mic opens: its download never counts as your reaction.
      final at = word;
      final ok = await _photo(at);
      if (!_alive) return;
      if (ok) state = state.copyWith(photos: {...state.photos, at.id});
      if (_skipping) return await _finish(const LookTiming(), () => ref.read(lookRepositoryProvider).skip(word));
      final rec = await _audio.record(
        maxMs: _maxAnswerMs + pause.inMilliseconds,
        silenceMs: 900,
        quietMs: pause.inMilliseconds,
        onReady: () {
          clock.start();
          Timer(pause, () {
            if (!_alive || state.phase != LookPhase.getReady) return;
            state = state.copyWith(phase: LookPhase.listening);
            // The clock is read when the picture is really on the screen, not when it was asked for.
            WidgetsBinding.instance.addPostFrameCallback((_) => shownAt ??= clock.elapsedMilliseconds);
          });
        },
      );
      if (!_alive) return;
      if (_skipping) return await _finish(const LookTiming(), () => ref.read(lookRepositoryProvider).skip(word));
      final from = shownAt;
      final span = from == null ? null : findSpeech(rec.wav, fromMs: from);
      // No voice after the picture: it is never sent as an answer (it would come back as a failure).
      if (span == null) return _again(tr('No te oí. Dilo un poco más alto.'));
      final timing = LookTiming.from(span, pictureAtMs: from ?? 0), voice = cutToSpeech(rec.wav, span);
      await _finish(timing, () => ref.read(lookRepositoryProvider).answer(word, voice, timing));
    } catch (e) {
      if (_alive) _again('$e');
    }
  }

  /// «No la sé»: closes the mic and shows the word.
  void skip() {
    if (state.phase != LookPhase.getReady && state.phase != LookPhase.listening) return;
    _skipping = true;
    _audio.stopRecording();
  }

  void next() {
    if (state.phase != LookPhase.result) return;
    unawaited(_audio.stopVoice());
    if (state.index + 1 >= round.words.length) {
      state = state.copyWith(phase: LookPhase.done);
      return;
    }
    state = state.copyWith(phase: LookPhase.ready, index: state.index + 1, message: '');
    unawaited(play());
  }

  void _again(String message) => state = state.copyWith(phase: LookPhase.ready, message: message);

  Future<void> _finish(LookTiming timing, Future<LookVerdict> Function() ask) async {
    state = state.copyWith(phase: LookPhase.checking);
    final w = word;
    final verdict = await ask();
    if (!_alive) return;
    if (verdict.result == LookResult.silent) return _again(verdict.feedback);
    final at = state.index;
    state = state.copyWith(phase: LookPhase.result, turns: [...state.turns, LookTurn(w, verdict, timing)]);
    await _audio.say(w.word);
    if (!_alive || verdict.result != LookResult.right) return;   // wrong: you read it and go on when you want
    await Future<void>.delayed(const Duration(milliseconds: 1200));
    if (_alive && state.phase == LookPhase.result && state.index == at) next();
  }
}

final lookControllerProvider = NotifierProvider.autoDispose.family<LookController, LookState, LookRound>(LookController.new);
