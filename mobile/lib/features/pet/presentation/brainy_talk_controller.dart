import 'dart:typed_data';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/network/api_client.dart';
import '../../../core/services/audio_service.dart';
import '../../session/data/session_repository.dart';
import '../data/pet.dart';
import '../data/pet_repository.dart';
import 'pet_providers.dart';

/// What Brainy's chat is doing now.
/// idle: waiting for the mic · starting: opening the speaking session · listening · checking (speech to text)
/// · thinking (waiting for Brainy: loader in its bubble) · speaking (Brainy's voice).
enum BrainyPhase { idle, starting, listening, checking, thinking, speaking }

/// One line of the chat. [me] = the student said it; below it, the gentle correction if there is one.
class BrainyMsg {
  const BrainyMsg({required this.me, required this.text, this.feedback, this.fixes = const []});
  final bool me;
  final String text;
  final String? feedback;
  final List<(String said, String correct)> fixes;
}

class BrainyTalkState {
  const BrainyTalkState({this.phase = BrainyPhase.idle, this.messages = const [], this.sessionId, this.status = '', this.left});
  final BrainyPhase phase;
  final List<BrainyMsg> messages;
  final int? sessionId;

  /// A short note under the mic («No te oí…», an error, «Brainy está cansado…»).
  final String status;

  /// Turns left today (null = what GET /pet said).
  final int? left;

  bool get busy => phase != BrainyPhase.idle;

  /// Brainy's latest line (null = it has not answered yet: its opening line is shown).
  String? get lastReply => messages.lastWhere((m) => !m.me, orElse: () => const BrainyMsg(me: false, text: '')).text.nullIfEmpty;

  BrainyTalkState copyWith({BrainyPhase? phase, List<BrainyMsg>? messages, int? sessionId, String? status, int? left}) => BrainyTalkState(
        phase: phase ?? this.phase,
        messages: messages ?? this.messages,
        sessionId: sessionId ?? this.sessionId,
        status: status ?? this.status,
        left: left ?? this.left,
      );
}

extension on String {
  String? get nullIfEmpty => isEmpty ? null : this;
}

/// The voice side of the chat (record, speak). Its own small interface so tests can run without a microphone.
abstract class BrainyVoice {
  Future<({Uint8List wav, bool heard})> record();
  void stopRecording();
  Future<void> say(String text);
}

class _AppVoice implements BrainyVoice {
  _AppVoice(this.audio);
  final AppAudio audio;

  @override
  Future<({Uint8List wav, bool heard})> record() async {
    final r = await audio.record(maxMs: 30000, silenceMs: 2000);
    return (wav: r.wav, heard: r.heard || r.maybeVoice);
  }

  @override
  void stopRecording() => audio.stopRecording();

  @override
  Future<void> say(String text) => audio.say(text);
}

final brainyVoiceProvider = Provider<BrainyVoice>((ref) => _AppVoice(ref.watch(audioProvider)));

/// The server side of the chat: a speaking session (Whisper turns, counts as speaking minutes) and Brainy's turns.
abstract class BrainyTalkApi {
  Future<int> start();
  Future<String> transcribe(int sessionId, Uint8List wav);
  Future<BrainyTurn> talk(List<Map<String, String>> messages, int sessionId);
  Future<void> finish(int sessionId);
}

class _ServerTalkApi implements BrainyTalkApi {
  _ServerTalkApi(this.session, this.pet);
  final SessionRepository session;
  final PetRepository pet;

  @override
  Future<int> start() => session.startConversation('brainy');
  @override
  Future<String> transcribe(int sessionId, Uint8List wav) => session.sendTurn(sessionId, wav);
  @override
  Future<BrainyTurn> talk(List<Map<String, String>> messages, int sessionId) => pet.talk(messages, sessionId: sessionId);
  @override
  Future<void> finish(int sessionId) => session.finishSpeaking(sessionId);
}

final brainyTalkApiProvider = Provider<BrainyTalkApi>((ref) => _ServerTalkApi(ref.watch(sessionRepositoryProvider), ref.watch(petRepositoryProvider)));

/// "Talk with Brainy": tap the mic, say something in English, Brainy answers in its bubble and out loud.
/// Talking cares for it (the server gives the hearts); the hearts refresh after each turn.
class BrainyTalkController extends Notifier<BrainyTalkState> {
  /// The server accepts up to 20 messages per turn.
  static const maxHistory = 20;

  /// Recording now: leaving the screen must close the mic.
  BrainyVoice? _recording;

  @override
  BrainyTalkState build() {
    // Leaving the screen closes the speaking session (it counts as minutes spoken).
    // The api is taken now: providers can't be read while this one is being disposed.
    final api = ref.read(brainyTalkApiProvider);
    // Riverpod 3 forbids reading `state` inside onDispose, so keep the last state at hand.
    var last = const BrainyTalkState();
    listenSelf((_, next) => last = next);
    ref.onDispose(() {
      _recording?.stopRecording();
      final id = last.sessionId;
      if (id != null && last.messages.any((m) => m.me)) {
        api.finish(id).catchError((Object _) {});
      }
    });
    return const BrainyTalkState();
  }

  BrainyTalkApi get _api => ref.read(brainyTalkApiProvider);
  BrainyVoice get _voice => ref.read(brainyVoiceProvider);

  /// What is sent to the server: Brainy's opening line, then the chat (the last one is always the student's).
  List<Map<String, String>> history(String opener) {
    final all = [
      {'role': 'assistant', 'content': opener},
      for (final m in state.messages) {'role': m.me ? 'user' : 'assistant', 'content': m.text},
    ];
    return all.length > maxHistory ? all.sublist(all.length - maxHistory) : all;
  }

  /// The mic button: starts a turn, or (while listening) stops recording.
  /// [opener]: Brainy's first line, when it is not its usual one (the topic of «Empezar»).
  Future<void> tap(PetState pet, {String? opener}) async {
    if (state.phase == BrainyPhase.listening) {
      _voice.stopRecording();
      return;
    }
    final talk = pet.talk;
    if (state.busy || talk == null || (state.left ?? talk.left) <= 0) return;
    state = state.copyWith(status: '');
    try {
      var id = state.sessionId;
      if (id == null) {
        state = state.copyWith(phase: BrainyPhase.starting);
        id = await _api.start();
        if (!ref.mounted) return;
        state = state.copyWith(sessionId: id);
      }
      state = state.copyWith(phase: BrainyPhase.listening);
      final voice = _recording = _voice;
      final rec = await voice.record();
      _recording = null;
      if (!ref.mounted) return;
      if (!rec.heard) {
        state = state.copyWith(phase: BrainyPhase.idle, status: tr('No te oí. Toca el micro y habla.'));
        return;
      }
      state = state.copyWith(phase: BrainyPhase.checking);
      final said = (await _api.transcribe(id, rec.wav)).trim();
      if (!ref.mounted) return;
      if (said.isEmpty) {
        state = state.copyWith(phase: BrainyPhase.idle, status: tr('No te entendí. Prueba otra vez.'));
        return;
      }
      await send(said, opener ?? talk.opener);
    } catch (e) {
      if (!ref.mounted) return;
      state = state.copyWith(phase: BrainyPhase.idle, status: '$e');
    }
  }

  /// Sends what the student said and shows/speaks Brainy's answer. A failed turn takes the line back out.
  Future<void> send(String said, String opener) async {
    final before = state.messages;
    final mine = BrainyMsg(me: true, text: said.length > 500 ? said.substring(0, 500) : said);
    state = state.copyWith(phase: BrainyPhase.thinking, messages: [...before, mine]);
    final BrainyTurn turn;
    try {
      turn = await _api.talk(history(opener), state.sessionId ?? 0);
    } on ApiException catch (e) {
      if (!ref.mounted) return;
      state = BrainyTalkState(
        messages: before,
        sessionId: state.sessionId,
        status: e.status == 429 ? tr('Brainy está cansado, vuelve mañana.') : e.message,
        left: e.status == 429 ? 0 : state.left,
      );
      return;
    }
    if (!ref.mounted) return;
    state = state.copyWith(
      phase: BrainyPhase.speaking,
      left: turn.left,
      messages: [
        ...before,
        BrainyMsg(me: true, text: mine.text, feedback: turn.feedback, fixes: turn.fixes),
        BrainyMsg(me: false, text: turn.reply),
      ],
    );
    // The hearts went up on the server: show them now.
    ref.invalidate(petProvider);
    await _voice.say(turn.reply);
    if (!ref.mounted) return;
    state = state.copyWith(phase: BrainyPhase.idle);
  }
}

final brainyTalkProvider = NotifierProvider.autoDispose<BrainyTalkController, BrainyTalkState>(BrainyTalkController.new);
