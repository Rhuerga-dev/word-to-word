import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../../core/l10n/tr.dart';
import '../../../../core/routing/routes.dart';
import '../../../../core/theme/app_theme.dart';
import '../../../pet/presentation/brainy_teach.dart';
import '../../../pet/presentation/pet_providers.dart';
import '../../../practice/presentation/practice_providers.dart';
import '../../../session/data/session_plan.dart';
import '../../../today/presentation/today_providers.dart';
import '../providers/journey_providers.dart';

/// Practicar with 3 tabs: everything there is, in three groups. It never waits for the server to be drawn.
class JourneyPracticePage extends ConsumerWidget {
  const JourneyPracticePage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    void run(List<SessionStep> steps, String title) => context.push(Routes.session, extra: SessionPlan(steps, title: title));

    final today = ref.watch(todayProvider).value, practice = ref.watch(practiceProvider).value, pet = ref.watch(petProvider).value;
    final offline = ref.watch(journeyProvider).value?.offline ?? false;
    bool has(String step) => today?.has(step) ?? true;
    final sound = defaultSound(), mistakes = practice?.mistakes ?? const [], cards = practice?.cards ?? const [];
    final ear = today == null || today.offline ? const <SessionStep>[] : [for (final e in today.ear) EarStep(e)];

    return RefreshIndicator(
      onRefresh: () => ref.read(journeyProvider.notifier).practised(),
      child: ListView(physics: const AlwaysScrollableScrollPhysics(), padding: const EdgeInsets.fromLTRB(20, 16, 20, 24), children: [
        Text(tr('Practicar'), style: W.display(26)),
        Text(offline ? tr('Sin internet solo funcionan tus fichas.') : tr('Lo que quieras, cuando quieras.'), style: const TextStyle(color: W.muted)),
        _label(tr('Hablar')),
        _tile(Icons.play_arrow, tr('Frases'), tr('Ves un dibujo o una escena y dices la frase'), () => context.push(Routes.sentences, extra: tr('Frases'))),
        if (pet?.talk != null) _tile(Icons.record_voice_over, tr('Hablar con Brainy'), tr('Una charla corta en inglés'), () => context.push(Routes.pet)),
        if (pet != null && (pet.teach?.canAsk ?? false)) _tile(Icons.lightbulb_outline, tr('Enséñale una palabra'), tr('Se la explicas a Brainy en inglés'), () => openBrainyTeach(context, ref, pet)),
        if (mistakes.isNotEmpty) _tile(Icons.replay, tr('Tus errores'), trn(mistakes.length, '{0} error para repasar', '{0} errores para repasar'), () => run([for (final m in mistakes) MistakeStep(m)], tr('Errores'))),
        if (has('narrate'))
          _tile(Icons.timer_outlined, tr('Narración'), tr('1 minuto sin parar'), () => run(const [NarrateStep()], tr('Narración')))
        else if (has('shadowing'))
          _tile(Icons.timer_outlined, tr('Repetir como un nativo'), tr('Escucha y repite 5 frases'), () => run(const [ShadowStep()], tr('Shadowing'))),
        _tile(Icons.headphones, tr('Clase completa'), tr('Fichas, oído, un sonido y hablar. También manos libres'), () => context.push(Routes.classicToday)),
        _label(tr('Palabras')),
        _tile(Icons.mic, tr('Mira y dilo'), tr('Ves una imagen y la dices en inglés'), () => context.push(Routes.look)),
        _tile(Icons.style_outlined, tr('Fichas'), cards.isEmpty ? tr('nada pendiente hoy') : tr('{0} para hoy', [cards.length]), () => context.push(Routes.words)),
        _tile(Icons.translate, tr('Verbos irregulares'), tr('Por familias: aprende y juega'), () => context.push(Routes.verbs)),
        if (ear.isNotEmpty || has('sound')) _label(tr('Oído')),
        if (ear.isNotEmpty) _tile(Icons.volume_up, tr('Reconoce palabras'), trn(ear.length, '{0} palabra para oír hoy', '{0} palabras para oír hoy'), () => run(ear, tr('Oído'))),
        if (has('sound')) _tile(Icons.track_changes, tr('Sonidos'), '/$sound/ · ${soundWords[sound]!.join(', ')}', () => run(SessionPlan.sound(sound).steps, tr('Sonido'))),
        const SizedBox(height: 14),
        Text(tr('Conversación, Describe la imagen, Shadowing y el chat escrito siguen en la web por ahora.'), style: const TextStyle(color: W.muted, fontSize: 14)),
      ]),
    );
  }

  Widget _label(String t) => Padding(padding: const EdgeInsets.only(top: 20, bottom: 8), child: Text(t, style: W.display(19)));

  Widget _tile(IconData icon, String title, String sub, VoidCallback onTap) => Card(
        margin: const EdgeInsets.only(bottom: 8),
        child: ListTile(
          minVerticalPadding: 12,
          leading: Icon(icon, color: W.accent),
          title: Text(title, style: const TextStyle(fontWeight: FontWeight.w700)),
          subtitle: Text(sub),
          trailing: const Icon(Icons.chevron_right),
          onTap: onTap,
        ),
      );
}
