import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/routing/routes.dart';
import '../../../core/theme/app_theme.dart';
import '../../session/data/session_plan.dart';
import '../../today/presentation/today_providers.dart';
import '../data/pet.dart';
import 'brainy_room.dart';
import 'brainy_teach.dart';
import 'pet_texts.dart';

/// «Modo Brainy»: the main screen is the pet. Talk with it, see its hearts, and start the daily session in one tap.
/// Nothing is taken away: the usual «Hoy» is one tap away.
class PetHome extends ConsumerWidget {
  const PetHome({super.key, required this.pet, this.onExercises});
  final PetState pet;
  final Future<void> Function(PetAction action)? onExercises;

  /// «Mi sesión de hoy»: starts today's session right away (the same plan as «Hoy»). Nothing to do → «Hoy».
  static Future<void> startSession(BuildContext context, WidgetRef ref) async {
    try {
      final d = await ref.read(todayProvider.future);
      final plan = d.offline ? SessionPlan.offline(d) : SessionPlan.fromToday(d);
      if (!context.mounted) return;
      if (plan.steps.isNotEmpty) {
        await context.push(Routes.session, extra: plan);
        return;
      }
    } catch (_) {}
    if (context.mounted) await context.push(Routes.classicToday);
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    return RefreshIndicator(
      onRefresh: () async {
        ref.invalidate(todayProvider); // the pet is fetched again when «Hoy» changes
        await ref.read(todayProvider.future);
      },
      child: ListView(
        padding: const EdgeInsets.fromLTRB(20, 14, 20, 24),
        children: [
          Text('${pet.name} · ${petStageName(pet)}', textAlign: TextAlign.center, style: const TextStyle(color: W.muted)),
          const SizedBox(height: 6),
          BrainyRoom(pet: pet, size: 210, onExercises: onExercises),
          // «Enséñale una palabra» (6b): only when Brainy has a due word to ask about (only in Modo Brainy).
          if (pet.teach?.canAsk ?? false) ...[
            const SizedBox(height: 10),
            OutlinedButton(
              key: const ValueKey('pet-home-teach'),
              style: OutlinedButton.styleFrom(shape: const StadiumBorder(), minimumSize: const Size.fromHeight(48)),
              onPressed: () => openBrainyTeach(context, ref, pet),
              child: Text(tr('Enséñale una palabra ({0})', [pet.teach!.due])),
            ),
          ],
          const SizedBox(height: 10),
          FilledButton(
            key: const ValueKey('pet-home-session'),
            style: FilledButton.styleFrom(backgroundColor: W.yellow, foregroundColor: W.yellowInk, shape: const StadiumBorder(), minimumSize: const Size.fromHeight(54)),
            onPressed: () => startSession(context, ref),
            child: Text(tr('Mi sesión de hoy')),
          ),
          const SizedBox(height: 4),
          TextButton(key: const ValueKey('pet-home-today'), onPressed: () => context.push(Routes.classicToday), child: Text(tr('Ver Hoy completo'))),
          TextButton(key: const ValueKey('pet-home-brain'), onPressed: () => context.push(Routes.pet), child: Text(tr('Ver su cerebro y su historia'))),
        ],
      ),
    );
  }
}
