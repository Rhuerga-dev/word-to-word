import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/network/api_client.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/mic_button.dart';
import '../../../core/widgets/w2w_loader.dart';
import '../../today/presentation/today_providers.dart';
import '../data/pet.dart';
import '../data/pet_repository.dart';
import 'brainy_talk_controller.dart';
import 'pet_figure.dart';
import 'pet_providers.dart';

/// «Enséñale una palabra» (6b), hands-free: Brainy asks what a word due for review means (out loud), listens
/// right away, and the server grades the spoken explanation. That answer IS the review of the word (FSRS).
/// Wrong → Brainy "didn't understand" and shows the easy definition. Right → Brainy uses the word.
///
/// loading · asking (Brainy says the question) · listening · checking (server) · answered (Brainy's reply)
/// · idle (waiting for the mic, e.g. after silence) · empty (nothing due now)
enum TeachPhase { loading, asking, listening, checking, answered, idle, empty }

class TeachState {
  const TeachState({this.phase = TeachPhase.loading, this.word, this.result, this.status = '', this.taught = 0});
  final TeachPhase phase;
  final TeachWord? word;
  final TeachResult? result;
  final String status;

  /// Words answered in this visit.
  final int taught;

  bool get busy => phase == TeachPhase.loading || phase == TeachPhase.asking || phase == TeachPhase.checking;

  TeachState copyWith({TeachPhase? phase, TeachWord? word, TeachResult? result, bool clearResult = false, String? status, int? taught}) => TeachState(
        phase: phase ?? this.phase,
        word: word ?? this.word,
        result: clearResult ? null : (result ?? this.result),
        status: status ?? this.status,
        taught: taught ?? this.taught,
      );
}

/// The server side (its own small interface so tests run without a server).
abstract class BrainyTeachApi {
  Future<TeachWord?> next();
  Future<TeachResult> answer(int wordId, Uint8List wav);
}

class _ServerTeachApi implements BrainyTeachApi {
  _ServerTeachApi(this.pet);
  final PetRepository pet;
  @override
  Future<TeachWord?> next() => pet.teachNext();
  @override
  Future<TeachResult> answer(int wordId, Uint8List wav) => pet.teachAnswer(wordId, wav);
}

final brainyTeachApiProvider = Provider<BrainyTeachApi>((ref) => _ServerTeachApi(ref.watch(petRepositoryProvider)));

class BrainyTeachController extends AutoDisposeNotifier<TeachState> {
  bool _gone = false;

  @override
  TeachState build() {
    final voice = ref.read(brainyVoiceProvider);
    ref.onDispose(() {
      _gone = true;
      voice.stopRecording();
    });
    return const TeachState();
  }

  BrainyTeachApi get _api => ref.read(brainyTeachApiProvider);
  BrainyVoice get _voice => ref.read(brainyVoiceProvider);

  void _set(TeachState s) {
    if (!_gone) state = s;
  }

  /// Opens the exercise: asks for the next due word and asks it out loud.
  Future<void> start() async {
    _set(state.copyWith(phase: TeachPhase.loading, status: '', clearResult: true));
    TeachWord? word;
    try {
      word = await _api.next();
    } on ApiException catch (e) {
      _set(state.copyWith(phase: TeachPhase.empty, status: e.message));
      return;
    }
    await _ask(word);
  }

  /// «Otra palabra»: the next due word (the server already sent it with the last answer).
  Future<void> nextWord() async {
    final next = state.result?.next;
    if (next == null) {
      _set(TeachState(phase: TeachPhase.empty, taught: state.taught));
      return;
    }
    await _ask(next);
  }

  Future<void> _ask(TeachWord? word) async {
    if (word == null) {
      _set(TeachState(phase: TeachPhase.empty, taught: state.taught));
      return;
    }
    _set(TeachState(phase: TeachPhase.asking, word: word, taught: state.taught));
    await _voice.say(word.question);
    if (_gone) return;
    await listen();
  }

  /// The mic: listens (hands-free it starts by itself after the question); while listening, a tap ends it.
  Future<void> tapMic() async {
    if (state.phase == TeachPhase.listening) {
      _voice.stopRecording();
      return;
    }
    if (state.phase == TeachPhase.idle && state.word != null && state.result == null) await listen();
  }

  Future<void> listen() async {
    final word = state.word;
    if (word == null) return;
    _set(state.copyWith(phase: TeachPhase.listening, status: ''));
    final rec = await _voice.record();
    if (_gone) return;
    if (!rec.heard) {
      _set(state.copyWith(phase: TeachPhase.idle, status: tr('No te oí. Toca el micro y explícale la palabra.')));
      return;
    }
    _set(state.copyWith(phase: TeachPhase.checking));
    final TeachResult r;
    try {
      r = await _api.answer(word.id, rec.wav);
    } on ApiException catch (e) {
      if (e.status == 422) {
        // That word is not due any more (answered elsewhere): go on with another one.
        await start();
        return;
      }
      _set(state.copyWith(phase: TeachPhase.idle, status: e.message));
      return;
    }
    if (r.silent) {
      _set(state.copyWith(phase: TeachPhase.idle, status: tr('No te entendí. Prueba otra vez.')));
      return;
    }
    _set(state.copyWith(phase: TeachPhase.answered, result: r, taught: state.taught + 1));
    // The review gave Brainy a snack and cleaned a bit: show it now.
    if (!_gone) {
      ref.invalidate(petProvider);
      ref.invalidate(todayProvider);
    }
    await _voice.say(r.say);
  }
}

final brainyTeachProvider = NotifierProvider.autoDispose<BrainyTeachController, TeachState>(BrainyTeachController.new);

/// The screen: Brainy with what it says, the word, the mic and, after the answer, how it went.
class BrainyTeachPage extends ConsumerStatefulWidget {
  const BrainyTeachPage({super.key, required this.pet});
  final PetState pet;

  @override
  ConsumerState<BrainyTeachPage> createState() => _BrainyTeachPageState();
}

class _BrainyTeachPageState extends ConsumerState<BrainyTeachPage> {
  @override
  void initState() {
    super.initState();
    Future.microtask(() => ref.read(brainyTeachProvider.notifier).start());
  }

  @override
  Widget build(BuildContext context) {
    final s = ref.watch(brainyTeachProvider);
    final pet = ref.watch(petProvider).valueOrNull ?? widget.pet;
    final r = s.result;
    final says = switch (s.phase) {
      TeachPhase.loading => null,
      TeachPhase.empty => s.taught > 0 ? 'Thank you! I learned a lot today.' : 'I know all my words for today. Thank you!',
      _ => r?.say ?? s.word?.question,
    };
    final status = switch (s.phase) {
      TeachPhase.loading => tr('Preparando…'),
      TeachPhase.asking => tr('Brainy te pregunta…'),
      TeachPhase.listening => tr('Te escucho… toca otra vez para terminar'),
      TeachPhase.checking => tr('Brainy está pensando…'),
      TeachPhase.answered => r == null ? '' : (r.understood ? tr('¡Brainy lo entendió!') : tr('Brainy no lo entendió.')),
      TeachPhase.idle => s.status.isNotEmpty ? s.status : tr('Toca el micro y explícale la palabra en inglés.'),
      TeachPhase.empty => s.status.isNotEmpty ? s.status : tr('No quedan palabras por repasar ahora. ¡Bien hecho!'),
    };
    final canMic = s.phase == TeachPhase.listening || (s.phase == TeachPhase.idle && s.word != null && r == null);
    return Scaffold(
      appBar: AppBar(title: Text(tr('Enséñale una palabra'))),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(20, 14, 20, 24),
        children: [
          _Bubble(text: says),
          const SizedBox(height: 4),
          Center(child: PetFigure(pet: pet, size: 180)),
          if (s.word != null && s.phase != TeachPhase.empty) ...[
            const SizedBox(height: 8),
            Text(s.word!.word, key: const ValueKey('teach-word'), textAlign: TextAlign.center, style: const TextStyle(fontSize: 30, fontWeight: FontWeight.w800)),
          ],
          const SizedBox(height: 10),
          if (s.phase != TeachPhase.empty && s.phase != TeachPhase.answered)
            Opacity(
              opacity: canMic ? 1 : 0.5,
              child: MicButton(
                key: const ValueKey('teach-mic'),
                recording: s.phase == TeachPhase.listening,
                onPressed: canMic ? () => ref.read(brainyTeachProvider.notifier).tapMic() : null,
              ),
            ),
          const SizedBox(height: 8),
          Text(status, key: const ValueKey('teach-status'), textAlign: TextAlign.center, style: const TextStyle(color: W.muted)),
          if (r != null) ...[
            const SizedBox(height: 12),
            _ResultCard(result: r),
            const SizedBox(height: 12),
            FilledButton(
              key: const ValueKey('teach-next'),
              style: FilledButton.styleFrom(backgroundColor: W.yellow, foregroundColor: W.yellowInk, shape: const StadiumBorder(), minimumSize: const Size.fromHeight(50)),
              onPressed: s.phase == TeachPhase.answered ? () => ref.read(brainyTeachProvider.notifier).nextWord() : null,
              child: Text(r.next == null ? tr('Terminar') : tr('Otra palabra')),
            ),
          ],
          if (s.phase == TeachPhase.empty) ...[
            const SizedBox(height: 12),
            FilledButton(
              key: const ValueKey('teach-done'),
              style: FilledButton.styleFrom(backgroundColor: W.yellow, foregroundColor: W.yellowInk, shape: const StadiumBorder(), minimumSize: const Size.fromHeight(50)),
              onPressed: () => Navigator.of(context).maybePop(),
              child: Text(tr('Volver con Brainy')),
            ),
          ],
        ],
      ),
    );
  }
}

class _Bubble extends StatelessWidget {
  const _Bubble({required this.text});
  final String? text;

  @override
  Widget build(BuildContext context) => Center(
        child: Container(
          key: const ValueKey('teach-says'),
          constraints: const BoxConstraints(maxWidth: 440, minHeight: 44),
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
          decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: const BorderRadius.only(topLeft: Radius.circular(16), topRight: Radius.circular(16), bottomRight: Radius.circular(16), bottomLeft: Radius.circular(4)),
            border: Border.all(color: W.line),
          ),
          child: text == null
              ? const W2WLoader.small()
              : Text(text!, textAlign: TextAlign.center, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15, height: 1.35)),
        ),
      );
}

/// What you said and, when Brainy didn't understand, the easy definition (and the translation).
class _ResultCard extends StatelessWidget {
  const _ResultCard({required this.result});
  final TeachResult result;

  @override
  Widget build(BuildContext context) => Container(
        key: const ValueKey('teach-result'),
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(14), border: Border.all(color: W.line)),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(tr('Dijiste:'), style: const TextStyle(color: W.muted, fontSize: 13)),
          Text(result.heard),
          if (!result.understood && result.definition.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(tr('Qué significa:'), style: const TextStyle(color: W.muted, fontSize: 13)),
            Text(result.definition, key: const ValueKey('teach-definition'), style: const TextStyle(fontWeight: FontWeight.w700)),
            if (result.translation.isNotEmpty) Text(result.translation, style: const TextStyle(color: W.muted)),
          ],
        ]),
      );
}

/// Opens «Enséñale una palabra» and, back on Brainy, refreshes it.
Future<void> openBrainyTeach(BuildContext context, WidgetRef ref, PetState pet) async {
  await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => BrainyTeachPage(pet: pet)));
  ref.invalidate(petProvider);
}
