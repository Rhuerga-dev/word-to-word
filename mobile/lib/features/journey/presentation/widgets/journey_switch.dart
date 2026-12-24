import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../providers/journey_providers.dart';

/// The same tab in the two apps: the path (3 tabs) or the usual screen (5 tabs).
class JourneySwitch extends ConsumerWidget {
  const JourneySwitch({super.key, required this.journey, required this.classic});
  final Widget journey, classic;

  @override
  Widget build(BuildContext context, WidgetRef ref) => ref.watch(journeyModeProvider) == true ? journey : classic;
}
