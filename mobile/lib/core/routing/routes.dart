/// Rutas de la app.
abstract class Routes {
  static const splash = '/splash';
  static const login = '/login';
  static const today = '/today';
  static const path = '/path';
  static const practice = '/practice';
  static const progress = '/progress';
  static const settings = '/settings';

  /// Tus palabras: el plan del día de fichas con repaso espaciado.
  static const words = '/words';

  /// Brainy, la mascota que aprende lo que tú aprendes.
  static const pet = '/pet';

  /// La pantalla «Hoy» de siempre, cuando el Modo Brainy ocupa la pestaña principal.
  static const classicToday = '/today-classic';

  /// Irregular verbs by family. The game gets its VerbsData in `extra`, a family page its VerbFamily.
  static const verbs = '/verbs';
  static const verbsGame = '/verbs/game';
  static const verbsFamily = '/verbs/family';

  /// «Mira y dilo»: name the picture in English, with the reaction time.
  static const look = '/look';

  /// «¿Qué está pasando?»: say what happens in a clip (path stage 3).
  static const sentences = '/sentences';

  /// The third tab when the server has the path: «Yo».
  static const me = '/me';

  /// What had its own tab, opened from «Yo» (3 tabs).
  static const myUnits = '/my/units';
  static const myProgress = '/my/progress';
  static const mySettings = '/my/settings';

  /// «Empezar»: the steps left today. With a StepId in `extra`, only that one.
  static const journeySession = '/journey/session';
  static const stageTest = '/journey/test';

  /// La sesión recibe su SessionPlan en `extra`.
  static const session = '/session';
}
