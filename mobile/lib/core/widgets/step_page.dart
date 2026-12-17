import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../services/hands_free.dart';
import '../theme/app_theme.dart';

/// Página de un ejercicio: contenido con scroll y la barra de abajo.
/// Con manos libres, la barra de abajo se oculta: la sesión muestra la del modo voz.
class StepPage extends ConsumerWidget {
  const StepPage({super.key, required this.children, this.bottom, this.padding = const EdgeInsets.fromLTRB(22, 14, 22, 22)});
  final List<Widget> children;
  final Widget? bottom;
  final EdgeInsets padding;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final handsFree = ref.watch(handsFreeProvider.select((s) => s.on));
    final showBottom = bottom != null && !handsFree;
    // Edge-to-edge: with no bar below, the list scrolls behind the gesture bar but its end stays clear of it.
    // (bottomPad and FeedbackBar already add that space themselves.)
    final inset = showBottom ? 0.0 : MediaQuery.paddingOf(context).bottom;
    return Column(children: [
      Expanded(child: ListView(padding: padding.copyWith(bottom: padding.bottom + inset), children: children)),
      if (showBottom) bottom!,
    ]);
  }
}

Widget stepKind(String t, {Color color = W.muted}) => Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: Text(t, style: TextStyle(fontWeight: FontWeight.w700, color: color, fontSize: 14)),
    );

/// The buttons at the bottom of a step. Adds the height of the system gesture/navigation bar (edge-to-edge),
/// so they are never under it. With the keyboard open that height is 0 (the keyboard already covers it).
Widget bottomPad(Widget child) => Builder(
      builder: (context) => Padding(padding: EdgeInsets.fromLTRB(20, 8, 20, 16 + MediaQuery.paddingOf(context).bottom), child: child),
    );
