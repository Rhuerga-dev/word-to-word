import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../features/auth/presentation/auth_controller.dart';
import '../../features/auth/presentation/login_page.dart';
import '../../features/home/presentation/home_shell.dart';
import '../../features/look/domain/entities/look.dart';
import '../../features/look/presentation/screens/look_page.dart';
import '../../features/path/presentation/path_page.dart';
import '../../features/pet/presentation/pet_page.dart';
import '../../features/practice/presentation/practice_page.dart';
import '../../features/progress/presentation/progress_page.dart';
import '../../features/settings/presentation/settings_page.dart';
import '../../features/session/data/session_plan.dart';
import '../../features/session/presentation/session_page.dart';
import '../../features/today/presentation/today_page.dart';
import '../../features/verbs/data/verbs.dart';
import '../../features/verbs/presentation/verbs_page.dart';
import '../../features/words/presentation/words_page.dart';
import 'routes.dart';
import '../widgets/w2w_loader.dart';

/// Decide a dónde va cada ruta según la sesión. Pura, para poder probarla sin pantallas.
String? authRedirect({required bool loading, required bool loggedIn, required String location}) {
  if (loading) return location == Routes.splash ? null : Routes.splash;
  if (!loggedIn) return location == Routes.login ? null : Routes.login;
  if (location == Routes.login || location == Routes.splash) return Routes.today;
  return null;
}

/// Irregular verbs: the list, the game and one family. Without the right `extra`
/// (for example from a link), the child pages go back to the list.
GoRoute verbsRoute({GlobalKey<NavigatorState>? parentNavigatorKey}) => GoRoute(
      path: Routes.verbs,
      parentNavigatorKey: parentNavigatorKey,
      builder: (_, _) => const VerbsPage(),
      routes: [
        GoRoute(
          path: 'game',
          redirect: (_, state) => state.extra is VerbsData ? null : Routes.verbs,
          builder: (_, state) => VerbsGamePage(data: state.extra! as VerbsData),
        ),
        GoRoute(
          path: 'family',
          redirect: (_, state) => state.extra is VerbFamily ? null : Routes.verbs,
          builder: (_, state) => VerbFamilyPage(family: state.extra! as VerbFamily),
        ),
      ],
    );

final routerProvider = Provider<GoRouter>((ref) {
  // Cuando cambia la sesión (entrar, salir, token caducado), el router vuelve a decidir.
  final refresh = ValueNotifier(0);
  ref.listen(authControllerProvider, (_, _) => refresh.value++);
  ref.onDispose(refresh.dispose);
  final rootKey = GlobalKey<NavigatorState>();

  return GoRouter(
    navigatorKey: rootKey,
    initialLocation: Routes.today,
    refreshListenable: refresh,
    redirect: (context, state) {
      final auth = ref.read(authControllerProvider);
      return authRedirect(loading: auth.isLoading && !auth.hasValue, loggedIn: auth.value != null, location: state.matchedLocation);
    },
    routes: [
      GoRoute(path: Routes.splash, builder: (_, _) => const W2WLoadingScreen()),
      GoRoute(path: Routes.login, builder: (_, _) => const LoginPage()),
      StatefulShellRoute.indexedStack(
        builder: (_, _, shell) => HomeShell(shell: shell),
        branches: [
          StatefulShellBranch(routes: [GoRoute(path: Routes.today, builder: (_, _) => const TodayPage())]),
          StatefulShellBranch(routes: [GoRoute(path: Routes.path, builder: (_, _) => const PathPage())]),
          StatefulShellBranch(routes: [GoRoute(path: Routes.practice, builder: (_, _) => const PracticePage())]),
          StatefulShellBranch(routes: [GoRoute(path: Routes.progress, builder: (_, _) => const ProgressPage())]),
          StatefulShellBranch(routes: [GoRoute(path: Routes.settings, builder: (_, _) => const SettingsPage())]),
        ],
      ),
      GoRoute(path: Routes.words, parentNavigatorKey: rootKey, builder: (_, _) => const WordsPage()),
      GoRoute(path: Routes.pet, parentNavigatorKey: rootKey, builder: (_, _) => const PetPage()),
      GoRoute(path: Routes.classicToday, parentNavigatorKey: rootKey, builder: (_, _) => const ClassicTodayPage()),
      GoRoute(path: Routes.look, parentNavigatorKey: rootKey, builder: (_, _) => const LookPage()),
      GoRoute(path: Routes.sentences, parentNavigatorKey: rootKey, builder: (_, _) => const LookPage(kind: LookKind.sentences)),
      verbsRoute(parentNavigatorKey: rootKey),
      GoRoute(
        path: Routes.session,
        parentNavigatorKey: rootKey,
        // Sin plan (p. ej. al abrir un enlace), se vuelve a Hoy.
        redirect: (_, state) => state.extra is SessionPlan ? null : Routes.today,
        pageBuilder: (_, state) => MaterialPage(fullscreenDialog: true, child: SessionPage(plan: state.extra! as SessionPlan)),
      ),
    ],
  );
});
