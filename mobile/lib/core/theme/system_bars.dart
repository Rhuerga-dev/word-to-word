import 'package:material_ui/material_ui.dart';
import 'package:flutter/services.dart';

/// System bars (status bar on top, navigation/gesture bar at the bottom).
///
/// The app draws edge-to-edge: behind both bars, on every Android version (Android 15+ forces it when the
/// app targets SDK 35+; MainActivity turns it on for older versions too). The bars are transparent and
/// each screen keeps its buttons out of them with SafeArea / MediaQuery.paddingOf.
class SystemBars {
  /// Dark icons, for the app's light backgrounds (the default everywhere).
  static const dark = SystemUiOverlayStyle(
    statusBarColor: Colors.transparent,
    statusBarIconBrightness: Brightness.dark, // Android
    statusBarBrightness: Brightness.light, // iOS: light background → dark text
    systemNavigationBarColor: Colors.transparent,
    systemNavigationBarDividerColor: Colors.transparent,
    systemNavigationBarIconBrightness: Brightness.dark,
  );

  /// White icons, for dark screens (Brainy's birth, the hands-free bar, the narration).
  static const light = SystemUiOverlayStyle(
    statusBarColor: Colors.transparent,
    statusBarIconBrightness: Brightness.light,
    statusBarBrightness: Brightness.dark,
    systemNavigationBarColor: Colors.transparent,
    systemNavigationBarDividerColor: Colors.transparent,
    systemNavigationBarIconBrightness: Brightness.light,
  );

  /// Call once before runApp.
  static Future<void> setUp() async {
    await SystemChrome.setEnabledSystemUIMode(SystemUiMode.edgeToEdge);
    SystemChrome.setSystemUIOverlayStyle(dark);
  }
}
