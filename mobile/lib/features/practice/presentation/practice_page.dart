import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../today/presentation/today_providers.dart';
import '../../../core/routing/routes.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/async_view.dart';
import '../../look/domain/entities/look.dart';
import '../../look/presentation/providers/look_providers.dart';
import '../../session/data/session_plan.dart';
import '../data/practice_repository.dart';
import 'practice_providers.dart';
import '../../../core/l10n/tr.dart';

/// Practicar: elige tú qué hacer. Todo suma puntos.
class PracticePage extends ConsumerWidget {
  const PracticePage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    void run(List<SessionStep> steps, String title) {
      if (steps.isNotEmpty) context.push(Routes.session, extra: SessionPlan(steps, title: title));
    }

    final ph = defaultSound();
    // Lo que el curso no tiene (en el de español: el taller de sonidos del inglés y la narración) no se ofrece.
    final today = ref.watch(todayProvider).value;
    bool has(String step) => today?.has(step) ?? true;
    return AsyncView<PracticeData>(
      value: ref.watch(practiceProvider),
      onRetry: () => ref.invalidate(practiceProvider),
      data: (d) => RefreshIndicator(
        onRefresh: () => ref.refresh(practiceProvider.future),
        child: ListView(padding: const EdgeInsets.fromLTRB(20, 16, 20, 24), children: [
          Text(tr('Practicar'), style: W.display(26)),
          Text(tr('Elige tú qué hacer. Todo suma puntos a tu meta.'), style: TextStyle(color: W.muted)),
          const SizedBox(height: 14),
          if (d.mistakes.isNotEmpty)
            Card(
              color: const Color(0xFFFFF7EC),
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14), side: const BorderSide(color: Color(0xFFF3D7B2))),
              child: ListTile(
                leading: const Icon(Icons.replay, color: Color(0xFFA85A00)),
                title: Text(trn(d.mistakes.length, '{0} error para repasar', '{0} errores para repasar'), style: const TextStyle(fontWeight: FontWeight.w700)),
                trailing: Text(tr('Repasar'), style: const TextStyle(color: W.accent, fontWeight: FontWeight.w700)),
                onTap: () => run([for (final m in d.mistakes) MistakeStep(m)], tr('Errores')),
              ),
            ),
          const SizedBox(height: 8),
          _label(tr('Hablar')),
          if (has('narrate'))
            _tile(Icons.timer_outlined, tr('Narración'), tr('1 minuto sin parar'), () => run(const [NarrateStep()], tr('Narración')))
          else if (has('shadowing'))
            // El mismo icono que la narración: uno nuevo no cabría en un parche.
            _tile(Icons.timer_outlined, tr('Repetir como un nativo'), tr('Escucha y repite 5 frases'), () => run(const [ShadowStep()], tr('Shadowing'))),
          _label(tr('Palabras y sonidos')),
          if (ref.watch(lookAvailableProvider(LookKind.words)).value ?? false)
            _tile(Icons.mic, tr('Mira y dilo'), tr('Ves una imagen y la dices en inglés'), () => context.push(Routes.look)),
          if (ref.watch(lookAvailableProvider(LookKind.sentences)).value ?? false)
            _tile(Icons.play_arrow, tr('¿Qué está pasando?'), tr('Ves una escena y dices la frase'), () => context.push(Routes.sentences)),
          _tile(Icons.style_outlined, tr('Fichas'), d.cards.isEmpty ? tr('nada pendiente hoy') : tr('{0} para hoy', [d.cards.length]),
              () => context.push(Routes.words)),
          // Irregular verbs by family (learn + game). Existing icon: a new one would not ship in a Shorebird patch.
          _tile(Icons.lightbulb_outline, tr('Verbos irregulares'), tr('Por familias: aprende y juega'),
              () => context.push(Routes.verbs)),
          if (has('sound'))
            _tile(Icons.track_changes, tr('Pronunciación'), '/$ph/ · ${soundWords[ph]!.join(', ')}', () => run(SessionPlan.sound(ph).steps, tr('Sonido'))),
          const SizedBox(height: 14),
          Text(tr('Conversación, Describe la imagen, Shadowing y el chat escrito siguen en la web por ahora.'), style: TextStyle(color: W.muted, fontSize: 14)),
        ]),
      ),
    );
  }

  Widget _label(String t) => Padding(
        padding: const EdgeInsets.only(top: 12, bottom: 8),
        child: Text(t.toUpperCase(), style: const TextStyle(letterSpacing: 1, fontWeight: FontWeight.w700, color: W.muted, fontSize: 13)),
      );

  Widget _tile(IconData icon, String title, String sub, VoidCallback? onTap) => Card(
        margin: const EdgeInsets.only(bottom: 8),
        child: ListTile(
          minVerticalPadding: 12,
          leading: Icon(icon, color: onTap == null ? W.muted : W.accent),
          title: Text(title, style: const TextStyle(fontWeight: FontWeight.w700)),
          subtitle: Text(sub),
          trailing: const Icon(Icons.chevron_right),
          enabled: onTap != null,
          onTap: onTap,
        ),
      );
}
