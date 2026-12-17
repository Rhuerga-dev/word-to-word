import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/theme/app_theme.dart';
import '../data/pet.dart';
import 'pet_actions.dart';
import 'pet_figure.dart';
import 'pet_texts.dart';

/// Brainy con lo que dice ahora (un globo con inglés muy fácil).
class PetWithBubble extends ConsumerWidget {
  const PetWithBubble({super.key, required this.pet, this.size = 230});
  final PetState pet;
  final double size;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final thanks = ref.watch(petThanksProvider);
    final care = pet.care;
    final text = thanks != null ? petThanks(thanks) : (care == null ? null : petBubble(care));
    return SizedBox(
      width: size * 1.25,
      height: size,
      child: Stack(alignment: Alignment.center, children: [
        PetFigure(pet: pet, size: size),
        if (text != null)
          Positioned(
            top: size * 0.04,
            right: 0,
            child: Container(
              key: const ValueKey('pet-bubble'),
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: const BorderRadius.only(topLeft: Radius.circular(14), topRight: Radius.circular(14), bottomRight: Radius.circular(14), bottomLeft: Radius.circular(3)),
                border: Border.all(color: W.line),
              ),
              child: Text(text, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
            ),
          ),
      ]),
    );
  }
}

/// How Brainy is and its four heart bars. No buttons: caring for it is studying and talking with it
/// (the one exercises link lives in [BrainyRoom]).
class PetNeedsCard extends StatelessWidget {
  const PetNeedsCard({super.key, required this.care});
  final PetCare care;

  @override
  Widget build(BuildContext context) {
    return Container(
      key: const ValueKey('pet-needs'),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(18)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Text(petMoodText(care), style: const TextStyle(fontWeight: FontWeight.w700)),
        const SizedBox(height: 4),
        Text(tr('Cuidarla es estudiar: háblale o haz tu sesión.'), style: const TextStyle(color: W.muted, fontSize: 13)),
        const SizedBox(height: 6),
        for (final n in PetNeed.values)
          Padding(
            padding: const EdgeInsets.only(top: 8),
            child: Row(children: [
              Expanded(child: Text(petNeedName(n))),
              PetHearts(key: ValueKey('hearts-${n.name}'), count: care.of(n), max: care.max, color: petNeedColors[n]!, label: petNeedName(n)),
            ]),
          ),
      ]),
    );
  }
}

/// Una barra de corazones dibujada con código (sin iconos): [count] llenos de [max].
class PetHearts extends StatelessWidget {
  const PetHearts({super.key, required this.count, required this.max, required this.color, this.label = '', this.size = 18});
  final int count, max;
  final Color color;
  final String label;
  final double size;

  @override
  Widget build(BuildContext context) => Semantics(
        label: '$label: ${tr('{0} de {1}', [count, max])}',
        child: CustomPaint(size: Size(size * max + 4.0 * (max - 1), size), painter: _HeartsPainter(count, max, color)),
      );
}

class _HeartsPainter extends CustomPainter {
  _HeartsPainter(this.count, this.max, this.color);
  final int count, max;
  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    final s = size.height;
    for (var i = 0; i < max; i++) {
      final o = Offset(i * (s + 4), 0);
      // Un corazón: dos arcos arriba y una punta abajo.
      final heart = Path()
        ..moveTo(o.dx + s * 0.5, o.dy + s * 0.92)
        ..cubicTo(o.dx - s * 0.20, o.dy + s * 0.45, o.dx + s * 0.10, o.dy - s * 0.10, o.dx + s * 0.5, o.dy + s * 0.28)
        ..cubicTo(o.dx + s * 0.90, o.dy - s * 0.10, o.dx + s * 1.20, o.dy + s * 0.45, o.dx + s * 0.5, o.dy + s * 0.92)
        ..close();
      canvas.drawPath(heart, Paint()..color = i < count ? color : W.line);
    }
  }

  @override
  bool shouldRepaint(covariant _HeartsPainter old) => old.count != count || old.max != max || old.color != color;
}
