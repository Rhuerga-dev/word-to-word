import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'app.dart';
import 'core/network/retry_policy.dart';
import 'core/theme/system_bars.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  // Draw behind the status and navigation bars on every Android version (see SystemBars).
  await SystemBars.setUp();
  // Never retry failed providers on their own (see appRetry): offline must not loop, and only a real 401 logs out.
  runApp(const ProviderScope(retry: appRetry, child: WordToWordApp()));
}
