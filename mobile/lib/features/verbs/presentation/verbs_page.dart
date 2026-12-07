import 'dart:math';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/network/api_client.dart';
import '../../../core/services/audio_service.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/async_view.dart';
import '../data/verbs.dart';

/// «Verbos irregulares por familias»: the 8 families (learn) and the game «¿De qué familia es?».
/// Opened from Practicar with a plain Navigator push (no new route). Only existing Material icons (Shorebird patch).
class VerbsPage extends ConsumerWidget {
  const VerbsPage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) => Scaffold(
        appBar: AppBar(title: Text(tr('Verbos irregulares'))),
        body: AsyncView<VerbsData>(
          value: ref.watch(verbsProvider),
          onRetry: () => ref.invalidate(verbsProvider),
          data: (d) => d.families.isEmpty
              ? Center(child: Padding(padding: const EdgeInsets.all(24), child: Text(tr('Todavía no hay verbos irregulares para tu curso.'), textAlign: TextAlign.center)))
              : ListView(padding: const EdgeInsets.fromLTRB(20, 12, 20, 32), children: [
                  Text(tr('Los irregulares no son un caos: casi todos siguen un patrón. Aprende la familia y te sabrás muchos de golpe.'),
                      style: const TextStyle(color: W.muted)),
                  const SizedBox(height: 14),
                  FilledButton.icon(
                    icon: const Icon(Icons.play_arrow),
                    label: Text(tr('Jugar: ¿De qué familia es?')),
                    onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => VerbsGamePage(data: d))),
                  ),
                  const SizedBox(height: 14),
                  for (final f in d.families)
                    Card(
                      margin: const EdgeInsets.only(bottom: 8),
                      child: ListTile(
                        minVerticalPadding: 12,
                        leading: CircleAvatar(backgroundColor: W.ringLight, child: Text('${f.id}', style: const TextStyle(fontWeight: FontWeight.w800, color: W.accent))),
                        title: Text(f.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                        subtitle: Text(f.pattern),
                        trailing: const Icon(Icons.chevron_right),
                        onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => VerbFamilyPage(family: f))),
                      ),
                    ),
                ]),
        ),
      );
}

/// Speaker button: reads [text] with the app's voice (stored audio → Azure → local; nothing breaks without it).
class _Say extends ConsumerWidget {
  const _Say(this.text);
  final String text;

  @override
  Widget build(BuildContext context, WidgetRef ref) => IconButton(
        visualDensity: VisualDensity.compact,
        tooltip: tr('Escuchar'),
        icon: const Icon(Icons.volume_up, size: 20, color: W.accent),
        onPressed: () => ref.read(audioProvider).say(text),
      );
}

/// «I *bought* it» → the marked word in bold on yellow, like the web.
class MarkedText extends StatelessWidget {
  const MarkedText(this.text, {super.key, this.style});
  final String text;
  final TextStyle? style;

  /// The example split in pieces: (text, marked).
  static List<(String, bool)> pieces(String text) {
    final out = <(String, bool)>[];
    var last = 0;
    for (final m in RegExp(r'\*(.+?)\*').allMatches(text)) {
      if (m.start > last) out.add((text.substring(last, m.start), false));
      out.add((m[1]!, true));
      last = m.end;
    }
    if (last < text.length) out.add((text.substring(last), false));
    return out;
  }

  static String plain(String text) => pieces(text).map((p) => p.$1).join();

  @override
  Widget build(BuildContext context) => Text.rich(
        TextSpan(style: style, children: [
          for (final (t, marked) in pieces(text))
            TextSpan(text: t, style: marked ? const TextStyle(fontWeight: FontWeight.w800, backgroundColor: W.yellow, color: W.yellowInk) : null),
        ]),
      );
}

/// One family: its trick, the table base / past / participle (each with audio) and the examples.
class VerbFamilyPage extends StatelessWidget {
  const VerbFamilyPage({super.key, required this.family});
  final VerbFamily family;

  @override
  Widget build(BuildContext context) {
    final f = family;
    Widget cell(String t, {bool bold = false}) => Row(mainAxisSize: MainAxisSize.min, children: [
          Flexible(child: Text(t, style: TextStyle(fontWeight: bold ? FontWeight.w800 : FontWeight.w500, fontSize: 16))),
          _Say(t),
        ]);
    Widget head(String t) => Padding(padding: const EdgeInsets.only(bottom: 6), child: Text(t, style: const TextStyle(color: W.muted, fontWeight: FontWeight.w700)));
    return Scaffold(
      appBar: AppBar(title: Text(tr('Familia {0}', [f.id]))),
      body: ListView(padding: const EdgeInsets.fromLTRB(20, 8, 20, 32), children: [
        Text(f.name, style: W.display(24)),
        Text(f.pattern, style: const TextStyle(color: W.muted, fontSize: 16)),
        const SizedBox(height: 12),
        Card(
          color: const Color(0xFFEFF8F2),
          child: ListTile(leading: const Icon(Icons.lightbulb_outline, color: W.good), title: Text(f.trick)),
        ),
        const SizedBox(height: 12),
        Table(
          columnWidths: const {0: FlexColumnWidth(), 1: FlexColumnWidth(), 2: FlexColumnWidth()},
          defaultVerticalAlignment: TableCellVerticalAlignment.middle,
          children: [
            TableRow(children: [head(tr('Hoy')), head(tr('Ayer')), head(tr('He…'))]),
            for (final v in f.verbs) TableRow(children: [cell(v.base, bold: true), cell(v.past), cell(v.participle)]),
          ],
        ),
        const SizedBox(height: 16),
        Text(tr('En una conversación').toUpperCase(), style: const TextStyle(letterSpacing: 1, fontWeight: FontWeight.w700, color: W.muted, fontSize: 13)),
        Row(children: [Expanded(child: MarkedText(f.dialogueEn, style: const TextStyle(fontSize: 16))), _Say(MarkedText.plain(f.dialogueEn))]),
        Text(f.dialogueEs, style: const TextStyle(color: W.muted)),
        const SizedBox(height: 16),
        Text(tr('Ejemplos').toUpperCase(), style: const TextStyle(letterSpacing: 1, fontWeight: FontWeight.w700, color: W.muted, fontSize: 13)),
        for (final v in f.verbs)
          Padding(
            padding: const EdgeInsets.only(top: 10),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('${v.base} · ${v.meaning}', style: const TextStyle(fontWeight: FontWeight.w700)),
              Row(children: [Expanded(child: MarkedText(v.example, style: const TextStyle(fontSize: 16))), _Say(MarkedText.plain(v.example))]),
              Text(v.exampleEs, style: const TextStyle(color: W.muted)),
              if (v.trap != null) Padding(padding: const EdgeInsets.only(top: 4), child: Text(v.trap!, style: const TextStyle(color: W.warn))),
            ]),
          ),
      ]),
    );
  }
}

enum _Stage { family, past, done }

/// The game: pick the family of a verb, then say or type its past. The server checks it (XP or a new review).
class VerbsGamePage extends ConsumerStatefulWidget {
  const VerbsGamePage({super.key, required this.data, this.random});
  final VerbsData data;

  /// Only for tests: a fixed order.
  final Random? random;

  @override
  ConsumerState<VerbsGamePage> createState() => _VerbsGamePageState();
}

class _VerbsGamePageState extends ConsumerState<VerbsGamePage> {
  late List<IrregularVerb> _list;
  final _past = TextEditingController();
  var _i = 0, _picked = 0, _right = 0, _xp = 0, _added = 0;
  var _stage = _Stage.family;
  var _busy = false, _recording = false;
  var _msg = '';
  VerbAnswer? _result;

  @override
  void initState() {
    super.initState();
    _list = ([...widget.data.practice]..shuffle(widget.random)).take(widget.data.rounds).toList();
  }

  @override
  void dispose() {
    _past.dispose();
    super.dispose();
  }

  IrregularVerb get _verb => _list[_i];

  void _pick(int id) => setState(() {
        _picked = id;
        _stage = _Stage.past;
        _msg = '';
      });

  Future<void> _send(Future<VerbAnswer> Function(VerbsRepository repo) call) async {
    setState(() {
      _busy = true;
      _msg = tr('Comprobando…');
    });
    try {
      final r = await call(ref.read(verbsRepositoryProvider));
      if (!mounted) return;
      setState(() {
        _result = r;
        _stage = _Stage.done;
        _msg = '';
        if (r.correct) {
          _right++;
          _xp += r.xp;
        }
        if (r.reviewAdded) _added++;
      });
      if (r.correct) ref.read(audioProvider).say(r.verb.past);
    } on ApiException catch (e) {
      if (mounted) setState(() => _msg = e.status == 503 ? tr('La evaluación de voz no está disponible ahora. Escríbelo.') : e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _check() {
    final past = _past.text.trim();
    if (past.isEmpty) {
      setState(() => _msg = tr('Escribe el pasado o dilo con el micrófono.'));
      return;
    }
    _send((repo) => repo.answer(_verb.base, _picked, past));
  }

  Future<void> _speak() async {
    final audio = ref.read(audioProvider);
    setState(() {
      _recording = true;
      _msg = tr('Grabando… di el pasado');
    });
    try {
      final r = await audio.record(maxMs: 3000, silenceMs: 700);
      if (!mounted) return;
      setState(() => _recording = false);
      if (!r.heard && !r.maybeVoice) {
        setState(() => _msg = tr('No te oí. Habla un poco más cerca.'));
        return;
      }
      await _send((repo) => repo.answerSpoken(_verb.base, _picked, r.wav));
    } catch (e) {
      if (mounted) {
        setState(() {
          _recording = false;
          _msg = '$e';
        });
      }
    }
  }

  void _next() => setState(() {
        _i++;
        _stage = _Stage.family;
        _result = null;
        _past.clear();
        _msg = '';
      });

  @override
  Widget build(BuildContext context) {
    final done = _i >= _list.length;
    return Scaffold(
      appBar: AppBar(title: Text(tr('¿De qué familia es?')), actions: [
        if (!done) Center(child: Padding(padding: const EdgeInsets.only(right: 16), child: Text('${_i + 1} / ${_list.length}'))),
      ]),
      body: done ? _end() : _round(),
    );
  }

  Widget _end() => ListView(padding: const EdgeInsets.all(24), children: [
        Text(tr('{0} de {1}', [_right, _list.length]), style: W.display(40), textAlign: TextAlign.center),
        const SizedBox(height: 8),
        Text(
          _right == _list.length
              ? tr('¡Perfecto! Te sabes las familias.')
              : _right * 2 >= _list.length
                  ? tr('¡Vas muy bien!')
                  : tr('Poco a poco: repasa las familias y vuelve a jugar.'),
          textAlign: TextAlign.center,
          style: const TextStyle(fontSize: 18),
        ),
        if (_xp > 0) Text('+$_xp XP', textAlign: TextAlign.center, style: const TextStyle(color: W.good, fontWeight: FontWeight.w800, fontSize: 18)),
        if (_added > 0) Text(trn(_added, '{0} verbo irá a tus repasos.', '{0} verbos irán a tus repasos.'), textAlign: TextAlign.center, style: const TextStyle(color: W.muted)),
        const SizedBox(height: 20),
        FilledButton(
          onPressed: () => setState(() {
            _list = ([...widget.data.practice]..shuffle(widget.random)).take(widget.data.rounds).toList();
            _i = _right = _xp = _added = 0;
            _stage = _Stage.family;
          }),
          child: Text(tr('Jugar otra vez')),
        ),
        const SizedBox(height: 8),
        OutlinedButton(onPressed: () => Navigator.of(context).pop(), child: Text(tr('Volver'))),
      ]);

  Widget _round() {
    final v = _verb;
    final fam = widget.data.family(v.family);
    return ListView(padding: const EdgeInsets.fromLTRB(20, 16, 20, 32), children: [
      Row(children: [Flexible(child: Text(v.base, style: W.display(40))), _Say(v.base)]),
      Text(v.meaning, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
      const SizedBox(height: 16),
      if (_stage == _Stage.family) ...[
        Text(tr('Elige su familia:'), style: const TextStyle(color: W.muted)),
        const SizedBox(height: 8),
        for (final f in widget.data.families)
          Card(
            margin: const EdgeInsets.only(bottom: 6),
            child: ListTile(
              dense: true,
              title: Text(f.pattern, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
              subtitle: Text(f.name),
              onTap: () => _pick(f.id),
            ),
          ),
      ],
      if (_stage == _Stage.past) ...[
        Text(
          _picked == v.family ? tr('✓ Familia correcta: {0}', [fam?.name ?? '']) : tr('Es de la familia {0}: {1} ({2})', [v.family, fam?.name ?? '', fam?.pattern ?? '']),
          style: TextStyle(color: _picked == v.family ? W.good : W.warn, fontWeight: FontWeight.w700),
        ),
        const SizedBox(height: 12),
        Text(tr('Ahora el pasado: ¿cómo dices «{0}» ayer?', [v.base])),
        const SizedBox(height: 8),
        TextField(
          controller: _past,
          autocorrect: false,
          enableSuggestions: false,
          textInputAction: TextInputAction.done,
          onSubmitted: (_) => _busy ? null : _check(),
          decoration: InputDecoration(hintText: tr('Escribe el pasado'), border: const OutlineInputBorder()),
        ),
        const SizedBox(height: 10),
        Row(children: [
          Expanded(child: FilledButton.icon(icon: const Icon(Icons.check), label: Text(tr('Comprobar')), onPressed: _busy || _recording ? null : _check)),
          if (widget.data.spoken) ...[
            const SizedBox(width: 10),
            Expanded(
              child: OutlinedButton.icon(
                icon: Icon(Icons.mic, color: _recording ? W.bad : null),
                label: Text(_recording ? tr('Listo') : tr('Decirlo')),
                onPressed: _busy
                    ? null
                    : () {
                        _recording ? ref.read(audioProvider).stopRecording() : _speak();
                      },
              ),
            ),
          ],
        ]),
        if (_msg.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 8), child: Text(_msg, style: const TextStyle(color: W.muted))),
      ],
      if (_stage == _Stage.done && _result != null) ..._verdict(_result!, fam),
    ]);
  }

  List<Widget> _verdict(VerbAnswer r, VerbFamily? fam) {
    final w = r.verb;
    return [
      Text(
        r.correct ? tr('✓ ¡Bien! +{0} XP', [r.xp]) : tr('Casi. Así es:'),
        style: TextStyle(color: r.correct ? W.good : W.warn, fontWeight: FontWeight.w800, fontSize: 18),
      ),
      if (r.score != null) Text(tr('Voz: {0}%', [r.score]), style: const TextStyle(color: W.muted)),
      const SizedBox(height: 8),
      Wrap(crossAxisAlignment: WrapCrossAlignment.center, children: [
        Text(w.base, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)), _Say(w.base),
        const Text('→ '), Text(w.past, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)), _Say(w.past),
        const Text('→ '), Text(w.participle, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)), _Say(w.participle),
      ]),
      Row(children: [Expanded(child: MarkedText(w.example, style: const TextStyle(fontSize: 16))), _Say(MarkedText.plain(w.example))]),
      Text(w.exampleEs, style: const TextStyle(color: W.muted)),
      if (w.trap != null) Padding(padding: const EdgeInsets.only(top: 6), child: Text(w.trap!, style: const TextStyle(color: W.warn))),
      if (!r.correct && fam != null)
        Padding(
          padding: const EdgeInsets.only(top: 6),
          child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            const Icon(Icons.lightbulb_outline, color: W.good, size: 20),
            const SizedBox(width: 6),
            Expanded(child: Text(fam.trick)),
          ]),
        ),
      if (r.reviewAdded) Padding(padding: const EdgeInsets.only(top: 6), child: Text(tr('Lo añadí a tus repasos: volverá mañana en tus fichas.'), style: const TextStyle(color: W.muted))),
      const SizedBox(height: 16),
      FilledButton(onPressed: _next, child: Text(tr('Siguiente'))),
    ];
  }
}
