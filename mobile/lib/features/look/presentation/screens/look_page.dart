import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../../core/l10n/tr.dart';
import '../../../../core/theme/app_theme.dart';
import '../../../../core/widgets/async_view.dart';
import '../../../../core/widgets/w2w_loader.dart';
import '../../domain/entities/look.dart';
import '../providers/look_providers.dart';

/// 1240 → «1,2 s».
String seconds(int ms) => '${(ms / 1000).toStringAsFixed(1).replaceAll('.', Lang.english ? '.' : ',')} s';

String speedText(LookSpeed s) => switch (s) {
      LookSpeed.instant => tr('Te sale sola'),
      LookSpeed.thinking => tr('La pensaste un poco'),
      LookSpeed.slow => tr('La sabes, pero tarda'),
    };

/// «Mira y dilo»: a big picture and your voice; it measures how fast the word comes out.
class LookPage extends ConsumerWidget {
  const LookPage({super.key, this.kind = LookKind.words});
  final LookKind kind;

  @override
  Widget build(BuildContext context, WidgetRef ref) => Scaffold(
        appBar: AppBar(title: Text(kind == LookKind.sentences ? tr('¿Qué está pasando?') : tr('Mira y dilo'))),
        body: SafeArea(
          child: AsyncView<LookRound>(
            value: ref.watch(lookRoundProvider(kind)),
            onRetry: () => ref.invalidate(lookRoundProvider(kind)),
            data: (r) => r.words.isEmpty
                ? Center(child: Text(tr('Todavía no hay dibujos para tu curso.')))
                : _Game(round: r, onAgain: () => ref.invalidate(lookRoundProvider(kind))),
          ),
        ),
      );
}

class _Game extends ConsumerWidget {
  const _Game({required this.round, required this.onAgain});
  final LookRound round;
  final VoidCallback onAgain;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final s = ref.watch(lookControllerProvider(round));
    final c = ref.read(lookControllerProvider(round).notifier);
    if (s.phase == LookPhase.done) {
      return _Summary(LookSummary(s.turns, before: round.avgReactionMs), slowMs: round.slowMs, photos: s.photos, onAgain: onAgain);
    }

    final word = round.words[s.index];
    final showPicture = s.phase == LookPhase.listening || s.phase == LookPhase.checking || s.phase == LookPhase.result;
    return Padding(
      padding: const EdgeInsets.fromLTRB(20, 8, 20, 20),
      child: Column(children: [
        Row(children: [
          Expanded(child: LinearProgressIndicator(value: s.turns.length / round.words.length, minHeight: 6, borderRadius: BorderRadius.circular(3), backgroundColor: W.line)),
          const SizedBox(width: 12),
          Text('${s.index + 1}/${round.words.length}', style: const TextStyle(color: W.muted, fontWeight: FontWeight.w700)),
        ]),
        Expanded(
          child: SingleChildScrollView(
            child: Column(children: [
              const SizedBox(height: 24),
              SizedBox(
                height: s.photos.contains(word.id) ? 300 : 210,
                child: Center(
                  child: showPicture
                      ? KeyedSubtree(key: const Key('look-picture'), child: _Picture(word, photo: s.photos.contains(word.id), size: 300))
                      : Text(s.phase == LookPhase.getReady ? tr('Preparado…') : '?', style: W.display(s.phase == LookPhase.getReady ? 26 : 90, color: W.muted)),
                ),
              ),
              const SizedBox(height: 12),
              if (s.phase == LookPhase.result && s.last != null) _Result(s.last!, slowMs: round.slowMs) else if (c.retrying && s.message.isEmpty && s.phase != LookPhase.checking) _Sentence(word.word) else _hint(s),
            ]),
          ),
        ),
        _button(s, c),
      ]),
    );
  }

  Widget _hint(LookState s) => Text(
        switch (s.phase) {
          LookPhase.ready when s.message.isNotEmpty => s.message,
          LookPhase.ready when round.kind == LookKind.sentences => tr('Verás una escena. Di en inglés qué está pasando, con la frase completa.'),
          LookPhase.ready => tr('Verás una imagen. Di la palabra en inglés lo antes que puedas.'),
          LookPhase.listening => tr('Dilo en inglés'),
          LookPhase.checking => tr('Comprobando…'),
          _ => '',
        },
        textAlign: TextAlign.center,
        style: TextStyle(fontSize: 18, color: s.message.isEmpty ? W.muted : W.warn),
      );

  Widget _button(LookState s, LookController c) => switch (s.phase) {
        LookPhase.ready => FilledButton.icon(icon: const Icon(Icons.mic), label: Text(s.turns.isEmpty && s.message.isEmpty ? tr('Empezar') : tr('Otra vez')), onPressed: c.play),
        LookPhase.getReady || LookPhase.listening when !s.canSkip => const SizedBox(height: 54),
        LookPhase.getReady || LookPhase.listening => SizedBox(height: 54, width: double.infinity, child: OutlinedButton(onPressed: c.skip, child: Text(tr('No la sé')))),
        LookPhase.checking => const SizedBox(height: 54, child: Center(child: W2WLoader())),
        _ when s.almost != null => Column(mainAxisSize: MainAxisSize.min, children: [
            FilledButton.icon(icon: const Icon(Icons.mic), label: Text(tr('Decirla completa')), onPressed: c.retry),
            TextButton(onPressed: c.next, child: Text(tr('Seguir'))),
          ]),
        _ => FilledButton(onPressed: c.next, child: Text(tr('Siguiente'))),
      };
}

/// The photo when it is ready; if not, the emoji.
class _Picture extends StatelessWidget {
  const _Picture(this.word, {required this.photo, required this.size});
  final LookWord word;
  final bool photo;
  final double size;

  @override
  Widget build(BuildContext context) {
    final emoji = Text(word.picture, style: TextStyle(fontSize: size > 100 ? 140 : size * .62, height: 1.2));
    if (!photo) return emoji;
    return ClipRRect(
      borderRadius: BorderRadius.circular(size > 100 ? 20 : 10),
      child: Image.network(word.photo!, width: size, height: size, fit: BoxFit.cover, gaplessPlayback: true, excludeFromSemantics: true, errorBuilder: (_, _, _) => emoji),
    );
  }
}

/// The word, whether it was right and the times.
class _Result extends StatelessWidget {
  const _Result(this.turn, {required this.slowMs});
  final LookTurn turn;
  final int slowMs;

  @override
  Widget build(BuildContext context) {
    final t = turn.timing, reaction = t.reactionMs, before = turn.word.lastReactionMs, almost = turn.verdict.result == LookResult.almost;
    final color = turn.right ? W.good : (almost ? W.warn : W.bad), sentence = turn.word.key.isNotEmpty;
    return Column(children: [
      sentence ? _Sentence(turn.word.word, missing: turn.verdict.missing, color: turn.right ? W.good : W.ink) : Text(turn.word.word, style: W.display(36, color: color)),
      const SizedBox(height: 4),
      Text(turn.verdict.feedback, textAlign: TextAlign.center, style: TextStyle(fontSize: almost ? 18 : 16, color: almost ? W.warn : null, fontWeight: almost ? FontWeight.w700 : null)),
      if (!turn.right && !almost && turn.verdict.heard.isNotEmpty) Text(tr('Oí: «{0}»', [turn.verdict.heard]), style: const TextStyle(color: W.muted)),
      if (turn.right) ...[
        const SizedBox(height: 16),
        if (reaction == null && turn.retried)
          const SizedBox.shrink()
        else if (reaction == null)
          Text(tr('Esta vez no pude medir el tiempo.'), style: const TextStyle(color: W.muted))
        else ...[
          Row(children: [
            _figure(tr('Reacción'), seconds(reaction)),
            _figure(tr('Al decirla'), seconds(t.speakMs ?? 0)),
            if (turn.verdict.score != null) _figure(tr('Pronunciación'), '${turn.verdict.score}'),
          ]),
          const SizedBox(height: 8),
          Text(
            [speedText(speedOf(reaction, slowMs: slowMs)), if (before != null) tr('la última vez: {0}', [seconds(before)])].join(' · '),
            textAlign: TextAlign.center,
            style: const TextStyle(color: W.muted),
          ),
        ],
      ],
    ]);
  }
}

/// The sentence, with what was missing marked in yellow.
class _Sentence extends StatelessWidget {
  const _Sentence(this.text, {this.missing, this.color = W.ink});
  final String text;
  final String? missing;
  final Color color;

  @override
  Widget build(BuildContext context) {
    final words = text.split(' '), at = words.indexOf('is');
    bool mark(int i) => switch (missing) {
          'is' => i == at,
          'ing' => i == at + 1,
          'subject' => i < at,
          _ => false,
        };
    return Text.rich(
      TextSpan(children: [
        for (final (i, w) in words.indexed) ...[
          if (i > 0) const TextSpan(text: ' '),
          TextSpan(text: w, style: mark(i) ? const TextStyle(backgroundColor: W.yellow, color: W.yellowInk) : null),
        ],
      ]),
      textAlign: TextAlign.center,
      style: W.display(28, color: color),
    );
  }
}

Widget _figure(String label, String value) => Expanded(
      child: Column(children: [
        Text(value, style: W.display(24)),
        Text(label, textAlign: TextAlign.center, style: const TextStyle(color: W.muted, fontSize: 14)),
      ]),
    );

class _Summary extends StatelessWidget {
  const _Summary(this.sum, {required this.slowMs, required this.photos, required this.onAgain});
  final Set<int> photos;
  final LookSummary sum;
  final int slowMs;
  final VoidCallback onAgain;

  @override
  Widget build(BuildContext context) {
    final avg = sum.avgReactionMs, before = sum.before, repeat = sum.toRepeat(slowMs: slowMs);
    return ListView(padding: const EdgeInsets.fromLTRB(20, 24, 20, 24), children: [
      Text(tr('Listo'), style: W.display(30)),
      const SizedBox(height: 16),
      Row(children: [
        _figure(tr('Aciertos'), '${sum.right}/${sum.turns.length}'),
        if (avg != null) _figure(tr('Reacción media'), seconds(avg)),
        _figure('XP', '+${sum.xp}'),
      ]),
      if (avg != null && before != null) ...[
        const SizedBox(height: 10),
        Text(
          avg < before ? tr('Más rápido que antes: tu media era {0}.', [seconds(before)]) : tr('Tu media era {0}.', [seconds(before)]),
          textAlign: TextAlign.center,
          style: TextStyle(color: avg < before ? W.good : W.muted, fontWeight: FontWeight.w700),
        ),
      ],
      if (repeat.isNotEmpty) ...[
        const SizedBox(height: 20),
        Text(tr('Volverán a salir'), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 17)),
        for (final t in repeat)
          ListTile(
            contentPadding: EdgeInsets.zero,
            leading: _Picture(t.word, photo: photos.contains(t.word.id), size: 48),
            title: Text(t.word.word, style: const TextStyle(fontWeight: FontWeight.w700)),
            subtitle: Text(t.word.translation),
            trailing: Text(t.right ? seconds(t.timing.reactionMs!) : tr('fallada'), style: TextStyle(color: t.right ? W.warn : W.bad)),
          ),
      ],
      const SizedBox(height: 20),
      FilledButton(onPressed: onAgain, child: Text(tr('Otra ronda'))),
      const SizedBox(height: 8),
      OutlinedButton(onPressed: () => Navigator.of(context).maybePop(), child: Text(tr('Volver'))),
    ]);
  }
}
