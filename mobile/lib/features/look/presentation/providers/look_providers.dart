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

final lookRepositoryProvider = Provider.family<LookRepository, LookKind>((ref, kind) {
  final remote = LookRemoteSource(ref.watch(apiProvider));
  return kind == LookKind.sentences ? SentenceRepositoryImpl(remote) : LookRepositoryImpl(remote);
});

/// Only what was failed lately (the last step of «Empezar»).
final lookMistakesRepositoryProvider = Provider.family<LookRepository, LookKind>((ref, kind) {
  final remote = LookRemoteSource(ref.watch(apiProvider));
  return kind == LookKind.sentences ? SentenceRepositoryImpl(remote, mistakes: true) : LookRepositoryImpl(remote, mistakes: true);
});

/// The answers of one stage test.
final lookTestRepositoryProvider = Provider.autoDispose.family<LookRepository, (LookKind, String)>((ref, test) {
  final (kind, id) = test;
  final remote = LookRemoteSource(ref.watch(apiProvider));
  return kind == LookKind.sentences ? SentenceRepositoryImpl(remote, testId: id) : LookRepositoryImpl(remote, testId: id);
});

final lookRoundProvider = FutureProvider.autoDispose.family<LookRound, LookKind>((ref, kind) => ref.watch(lookRepositoryProvider(kind)).round());

/// Whether to offer the game: the server answers 404 when it is off for this account or course.
final lookAvailableProvider = FutureProvider.family<bool, LookKind>((ref, kind) async {
  try {
    return (await ref.watch(lookRepositoryProvider(kind)).round()).words.isNotEmpty;
  } catch (_) {
    return false;
  }
});

/// ready → (tap) getReady → listening (picture on screen) → checking → result → next… → done
enum LookPhase { ready, getReady, listening, checking, result, done }

class LookState {
  const LookState({this.phase = LookPhase.ready, this.index = 0, this.turns = const [], this.message = '', this.photos = const {}, this.canSkip = false, this.almost, this.testGone});
  final LookPhase phase;
  final int index;
  final List<LookTurn> turns;
  final String message;

  /// Words whose photo is ready to be shown at once; the others show their emoji.
  final Set<int> photos;

  /// «No la sé» is offered only after a while: it sits where «Siguiente» was, and it was tapped by mistake.
  final bool canSkip;

  /// A sentence with one thing missing, waiting to be said again (it is not in [turns] yet).
  final LookTurn? almost;

  /// Stage test only: the server does not have it any more (it expired or it is finished), so saying it again is useless.
  final ApiException? testGone;

  LookTurn? get last => almost ?? turns.lastOrNull;

  LookState copyWith({LookPhase? phase, int? index, List<LookTurn>? turns, String? message, Set<int>? photos, bool canSkip = false, LookTurn? almost}) =>
      LookState(phase: phase ?? this.phase, index: index ?? this.index, turns: turns ?? this.turns, message: message ?? this.message, photos: photos ?? this.photos, canSkip: canSkip, almost: almost);
}

class LookController extends Notifier<LookState> {
  LookController(this.round);
  final LookRound round;

  /// The mic opens first and the picture comes after this pause: it gives the noise level of the room, and the
  /// recorder's start-up time is not counted as yours.
  static const pause = Duration(milliseconds: 500);
  int get _maxAnswerMs => _sentences ? 9000 : 7000;
  bool get _sentences => round.kind == LookKind.sentences;

  /// How long the picture is on screen before «No la sé» appears.
  static const skipAfter = Duration(milliseconds: 2500), skipSentenceAfter = Duration(milliseconds: 4000);

  var _alive = true, _skipping = false, _retrying = false;

  /// Saying again a sentence that was «almost».
  bool get retrying => _retrying;
  Timer? _skipTimer;
  late final AppAudio _audio;

  LookWord get word => round.words[state.index];

  LookRepository get _repo {
    final test = round.testId;
    return test == null ? ref.read(lookRepositoryProvider(round.kind)) : ref.read(lookTestRepositoryProvider((round.kind, test)));
  }

  @override
  LookState build() {
    _audio = ref.read(audioProvider);
    ref.onDispose(() {
      _alive = false;
      _skipTimer?.cancel();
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
    _skipTimer?.cancel();
    final clock = Stopwatch();
    int? shownAt;
    try {
      // The photo is in memory BEFORE the mic opens: its download never counts as your reaction.
      final at = word;
      final ok = await _photo(at);
      if (!_alive) return;
      if (ok) state = state.copyWith(photos: {...state.photos, at.id});
      final rec = await _audio.record(
        maxMs: _maxAnswerMs + pause.inMilliseconds,
        silenceMs: _sentences ? 1200 : 900,   // people stop to think inside a sentence
        quietMs: pause.inMilliseconds,
        onReady: () {
          clock.start();
          Timer(pause, () {
            if (!_alive || state.phase != LookPhase.getReady) return;
            state = state.copyWith(phase: LookPhase.listening);
            final at = state.index;
            _skipTimer = Timer(_sentences ? skipSentenceAfter : skipAfter, () {
              if (_alive && state.phase == LookPhase.listening && state.index == at) state = state.copyWith(canSkip: true);
            });
            // The clock is read when the picture is really on the screen, not when it was asked for.
            WidgetsBinding.instance.addPostFrameCallback((_) => shownAt ??= clock.elapsedMilliseconds);
          });
        },
      );
      if (!_alive) return;
      final from = shownAt;
      // «No la sé» after having said something: what was said counts, not the tap (a tap is far shorter than a word).
      final span = from == null ? null : findSpeech(rec.wav, fromMs: from, minMs: _skipping ? 200 : 60);
      if (_skipping && span == null) return await _finish(const LookTiming(), () => _repo.skip(word));
      // No voice after the picture: it is never sent as an answer (it would come back as a failure).
      if (span == null) return _again(tr('No te oí. Dilo un poco más alto.'));
      final timing = _retrying ? const LookTiming() : LookTiming.from(span, pictureAtMs: from ?? 0), voice = cutToSpeech(rec.wav, span);
      await _finish(timing, () => _repo.answer(word, voice, timing));
    } catch (e) {
      if (!_alive) return;
      if (round.isTest && e is ApiException && (e.status == 404 || e.status == 422)) {
        state = LookState(phase: LookPhase.ready, index: state.index, turns: state.turns, testGone: e);
        return;
      }
      _again('$e');
    }
  }

  /// «No la sé»: closes the mic and shows the word.
  void skip() {
    if (state.phase != LookPhase.listening || !state.canSkip) return;
    _skipping = true;
    _audio.stopRecording();
  }

  /// Say the whole sentence now that you have seen what was missing.
  void retry() {
    if (state.phase != LookPhase.result || state.almost == null) return;
    unawaited(_audio.stopVoice());
    _retrying = true;
    state = state.copyWith(phase: LookPhase.ready, message: '');
    unawaited(play());
  }

  void next() {
    if (state.phase != LookPhase.result) return;
    unawaited(_audio.stopVoice());
    _retrying = false;
    final left = state.almost;
    if (left != null) state = state.copyWith(turns: [...state.turns, left]);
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
    final turn = LookTurn(w, verdict, timing, retried: _retrying);
    state = verdict.result == LookResult.almost && !_retrying && !round.isTest
        ? state.copyWith(phase: LookPhase.result, almost: turn)
        : state.copyWith(phase: LookPhase.result, turns: [...state.turns, turn]);
    if (!round.isTest) await _audio.say(w.word);   // a test does not tell you the answer
    if (!_alive || (verdict.result != LookResult.right && !round.isTest)) return;   // wrong: you read it and go on when you want
    await Future<void>.delayed(const Duration(milliseconds: 1200));
    if (_alive && state.phase == LookPhase.result && state.index == at) next();
  }
}

final lookControllerProvider = NotifierProvider.autoDispose.family<LookController, LookState, LookRound>(LookController.new);
