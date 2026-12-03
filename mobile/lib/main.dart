import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'app.dart';
import 'core/theme/system_bars.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  // Draw behind the status and navigation bars on every Android version (see SystemBars).
  await SystemBars.setUp();
  runApp(const ProviderScope(child: WordToWordApp()));
}
