import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../../core/l10n/tr.dart';
import '../../../../core/routing/routes.dart';
import '../../../../core/theme/app_theme.dart';
import '../../../pet/presentation/pet_card.dart';
import '../../domain/entities/journey.dart';
import '../providers/journey_providers.dart';
import 'journey_today_page.dart' show PathBar;

/// Yo: the whole path, the test of your stage and what used to have its own tab (progress, units, settings).
class MePage extends ConsumerWidget {
  const MePage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final answer = ref.watch(journeyProvider).value, j = answer?.journey;
    if (j == null) return const SizedBox.shrink();
    return RefreshIndicator(
      onRefresh: () => ref.read(journeyProvider.notifier).refresh(),
      child: ListView(physics: const AlwaysScrollableScrollPhysics(), padding: const EdgeInsets.fromLTRB(20, 16, 20, 24), children: [
        Row(children: [
          Expanded(child: Text(tr('Tu camino'), style: W.display(26))),
          IconButton(tooltip: tr('Ajustes'), icon: const Icon(Icons.settings, color: W.muted), onPressed: () => context.push(Routes.mySettings)),
        ]),
        const SizedBox(height: 8),
        PathBar(percent: j.stage.percent),
        const SizedBox(height: 16),
        for (final s in j.stages)
          s.state == StageState.current ? _Current(stage: j.stage, ready: s.ready, offline: answer!.offline) : _Row(s),
        const SizedBox(height: 12),
        _tile(Icons.bar_chart, tr('Progreso'), tr('Racha, minutos, liga y logros'), () => context.push(Routes.myProgress)),
        const PetCard(),
        const SizedBox(height: 12),
        _tile(Icons.map_outlined, tr('Unidades'), tr('El camino por temas, con su conversación'), () => context.push(Routes.myUnits)),
        _tile(Icons.settings, tr('Ajustes'), tr('Recordatorio, español, Brainy y tu cuenta'), () => context.push(Routes.mySettings)),
      ]),
    );
  }

  Widget _tile(IconData icon, String title, String sub, VoidCallback onTap) => Card(
        margin: const EdgeInsets.only(bottom: 8),
        child: ListTile(
          leading: Icon(icon, color: W.accent),
          title: Text(title, style: const TextStyle(fontWeight: FontWeight.w700)),
          subtitle: Text(sub),
          trailing: const Icon(Icons.chevron_right),
          onTap: onTap,
        ),
      );
}

class _Row extends StatelessWidget {
  const _Row(this.s);
  final StageRow s;

  @override
  Widget build(BuildContext context) {
    final done = s.state == StageState.done;
    return Semantics(
      label: done ? tr('Hecho') : (s.ready ? tr('Cerrada') : null),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 4),
        child: Row(children: [
          CircleAvatar(
            radius: 16,
            backgroundColor: done ? W.good : const Color(0xFFE3E8EF),
            child: done
                ? const Icon(Icons.check, size: 18, color: Colors.white)
                : Text('${s.number}', textScaler: TextScaler.noScaling, style: const TextStyle(color: W.muted, fontWeight: FontWeight.w700)),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(tr(s.title), style: TextStyle(fontSize: 16, color: done ? W.ink : W.muted, fontWeight: done ? FontWeight.w700 : FontWeight.w400)),
              if (!s.ready) Text(tr('Próximamente'), style: const TextStyle(color: W.warn, fontSize: 13)),
            ]),
          ),
          const SizedBox(width: 8),
          if (!done && s.ready) const Icon(Icons.lock_outline, size: 18, color: W.muted) else Text(s.level, style: const TextStyle(color: W.muted, fontSize: 13)),
        ]),
      ),
    );
  }
}

/// Your stage, open: an example and its test (or what is missing to do it).
class _Current extends StatelessWidget {
  const _Current({required this.stage, required this.ready, required this.offline});
  final JourneyStage stage;
  final bool ready, offline;

  @override
  Widget build(BuildContext context) {
    final test = stage.test;
    return Container(
      margin: const EdgeInsets.symmetric(vertical: 8),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(color: W.card, borderRadius: BorderRadius.circular(18), border: Border.all(color: W.accent, width: 2)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Text(tr('Etapa {0} · {1}', [stage.number, stage.level]), style: const TextStyle(color: W.accent, fontWeight: FontWeight.w700)),
        const SizedBox(height: 2),
        Text(tr(stage.title), style: W.display(21)),
        if (stage.example.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 6), child: Text('«${stage.example}»', style: const TextStyle(color: W.muted, fontSize: 16))),
        const SizedBox(height: 14),
        if (!ready)
          Text(tr('Próximamente'), style: const TextStyle(color: W.warn, fontWeight: FontWeight.w700))
        else ...[
          if (test.needs.isNotEmpty) ...[
            Text(tr('Para pasar de etapa te falta:'), style: const TextStyle(fontWeight: FontWeight.w700)),
            for (final n in test.needs) Padding(padding: const EdgeInsets.only(top: 4), child: Text('• ${trKnown(n)}')),
            if (test.unlocked) const SizedBox(height: 12),
          ],
          if (test.needsChat)
            // The answers are there; without the chat, not even 10 of 10 would pass.
            FilledButton(onPressed: offline ? null : () => context.push(Routes.journeySession, extra: StepId.talk), child: Text(tr('Hablar con Brainy')))
          else if (test.ready)
            FilledButton(onPressed: offline ? null : () => context.push(Routes.stageTest), child: Text(tr('Hacer la prueba')))
          else if (test.needs.isEmpty)
            Text(tr('La prueba se abre cuando practiques un poco más.'), style: const TextStyle(color: W.muted)),
          if (test.unlocked && offline) Padding(padding: const EdgeInsets.only(top: 6), child: Text(tr('Para esto hace falta internet.'), textAlign: TextAlign.center, style: const TextStyle(color: W.muted))),
        ],
      ]),
    );
  }
}
