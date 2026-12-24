import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/services/app_update.dart';
import '../../../core/storage/offline_cache.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/l10n/tr.dart';
import '../../../core/widgets/w2w_loader.dart';
import '../../journey/presentation/providers/journey_providers.dart';
import '../../today/presentation/today_providers.dart';
import '../../experiments/data/brainy_experiment.dart';
import '../../pet/data/pet.dart';
import '../../pet/presentation/pet_birth.dart';
import '../../pet/presentation/pet_providers.dart';
import '../../../core/services/reminder_service.dart';
import '../../../core/services/brainy_alerts.dart';

/// Las 5 pestañas con la barra de abajo. Cada pestaña guarda su posición al cambiar.
/// When the server has the path for this account, 3 tabs: Hoy · Practicar · Yo.
class HomeShell extends ConsumerStatefulWidget {
  const HomeShell({super.key, required this.shell});
  final StatefulNavigationShell shell;

  @override
  ConsumerState<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends ConsumerState<HomeShell> {
  @override
  void initState() {
    super.initState();
    // ¿Hay versión nueva en Play? Una vez al entrar.
    WidgetsBinding.instance.addPostFrameCallback((_) => ref.read(appUpdateProvider.notifier).check());
  }

  bool _birthShown = false;

  /// La bienvenida de la mascota (nacimiento y nombre), una sola vez. Encima de todo, a pantalla completa.
  void _welcome(PetState pet) {
    if (_birthShown) return;
    _birthShown = true;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      Navigator.of(context, rootNavigator: true).push(MaterialPageRoute<void>(fullscreenDialog: true, builder: (_) => PetBirthPage(pet: pet)));
    });
  }

  /// Branches of the router: Hoy, Camino, Practicar, Progreso, Ajustes, Yo.
  static const _practice = 2, _me = 5;

  /// 3 tabs → branch of each one.
  static const _journeyTabs = [0, _practice, _me];

  @override
  Widget build(BuildContext context) {
    final shell = widget.shell;
    final pet = ref.watch(petProvider).value;
    if (pet != null) {
      if (!pet.welcomed) _welcome(pet);
      // Los recordatorios hablan con la voz de la mascota: en cuanto se sabe su nombre, se reprograman.
      ref.read(reminderServiceProvider).setPetName(pet.name);
    }
    final offline = ref.watch(offlineProvider);
    final update = ref.watch(appUpdateProvider);
    ref.watch(brainyAlertsSyncProvider); // avisos de la mascota (solo en Modo Brainy)
    ref.watch(brainyExperimentReporterProvider); // experimento A/B: informa del Modo Brainy en uso (si lo hay)
    final journey = ref.watch(journeyModeProvider);
    if (journey == null) {
      ref.watch(todayProvider);   // both apps use it: it loads meanwhile
      return const W2WLoadingScreen();   // a moment, so that one app never flashes before the other
    }
    if (!journey && shell.currentIndex == _me) {
      // The path was just turned off for this account while «Yo» was open.
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) shell.goBranch(0);
      });
    }
    return Scaffold(
      backgroundColor: W.callBg,
      body: SafeArea(
        child: Column(children: [
          if (offline)
            Container(
              width: double.infinity,
              color: const Color(0xFFFFF7EC),
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
              child: Text(tr('Sin conexión: ves lo guardado. Las fichas que hagas se suben al volver.'), style: TextStyle(color: Color(0xFF6B4A1E), fontSize: 13.5)),
            ),
          if (update != UpdateStage.none) _UpdateBanner(stage: update),
          Expanded(child: shell),
        ]),
      ),
      bottomNavigationBar: journey ? _journeyBar(shell) : NavigationBar(
        selectedIndex: shell.currentIndex == _me ? 0 : shell.currentIndex,
        onDestinationSelected: (i) => shell.goBranch(i, initialLocation: i == shell.currentIndex),
        destinations: [
          NavigationDestination(icon: const Icon(Icons.home_outlined), selectedIcon: const Icon(Icons.home), label: tr('Hoy')),
          NavigationDestination(icon: const Icon(Icons.map_outlined), selectedIcon: const Icon(Icons.map), label: tr('Camino')),
          NavigationDestination(icon: const Icon(Icons.mic_none), selectedIcon: const Icon(Icons.mic), label: tr('Practicar')),
          NavigationDestination(icon: const Icon(Icons.bar_chart_outlined), selectedIcon: const Icon(Icons.bar_chart), label: tr('Progreso')),
          // Icons.settings ya va en la fuente de iconos de la 1.0.14 (un parche de Shorebird no puede añadir iconos nuevos).
          NavigationDestination(icon: const Icon(Icons.settings), label: tr('Ajustes')),
        ],
      ),
    );
  }

  Widget _journeyBar(StatefulNavigationShell shell) {
    final at = _journeyTabs.indexOf(shell.currentIndex), tab = at < 0 ? 2 : at;   // the old tabs belong to «Yo» now
    return NavigationBar(
      selectedIndex: tab,
      onDestinationSelected: (i) => shell.goBranch(_journeyTabs[i], initialLocation: i == tab),
      destinations: [
        NavigationDestination(icon: const Icon(Icons.home_outlined), selectedIcon: const Icon(Icons.home), label: tr('Hoy')),
        NavigationDestination(icon: const Icon(Icons.mic_none), selectedIcon: const Icon(Icons.mic), label: tr('Practicar')),
        NavigationDestination(icon: const Icon(Icons.map_outlined), selectedIcon: const Icon(Icons.map), label: tr('Yo')),
      ],
    );
  }
}

/// El aviso de versión nueva: "Actualizar" → se descarga → "Reiniciar".
class _UpdateBanner extends ConsumerWidget {
  const _UpdateBanner({required this.stage});
  final UpdateStage stage;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final c = ref.read(appUpdateProvider.notifier);
    final (text, action, onTap) = switch (stage) {
      UpdateStage.available => (tr('Hay una versión nueva de W2W.'), tr('Actualizar'), c.download),
      UpdateStage.downloading => (tr('Descargando la versión nueva…'), null, null),
      UpdateStage.ready => (tr('La versión nueva está lista.'), tr('Reiniciar'), c.install),
      UpdateStage.none => ('', null, null),
    };
    return Container(
      width: double.infinity,
      color: W.navy,
      padding: const EdgeInsets.fromLTRB(16, 6, 6, 6),
      child: Row(children: [
        const Icon(Icons.system_update, color: Colors.white, size: 20),
        const SizedBox(width: 10),
        Expanded(child: Text(text, style: const TextStyle(color: Colors.white, fontSize: 14))),
        if (stage == UpdateStage.downloading)
          const Padding(
            padding: EdgeInsets.all(12),
            child: W2WLoader.small(color: Colors.white),
          ),
        if (action != null)
          TextButton(
            style: TextButton.styleFrom(foregroundColor: W.yellow),
            onPressed: onTap,
            child: Text(action, style: const TextStyle(fontWeight: FontWeight.w700)),
          ),
        if (stage == UpdateStage.available)
          IconButton(
            tooltip: tr('Ahora no'),
            onPressed: c.dismiss,
            icon: const Icon(Icons.close, color: Colors.white70, size: 20),
          ),
      ]),
    );
  }
}
