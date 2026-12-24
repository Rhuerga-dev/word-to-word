import '../../../../core/l10n/tr.dart';
import '../../domain/entities/journey.dart';
import '../../domain/usecases/closing_words.dart';

String stageLine(JourneyStage s) => tr('Etapa {0} · {1}', [s.number, tr(s.title)]);

/// «Bien. Ahora, frases».
String handoverText(StepId next) => switch (next) {
      StepId.images => tr('Ahora, imágenes'),
      StepId.sentences => tr('Ahora, frases'),
      StepId.talk => tr('Ahora, úsalo con Brainy'),
      StepId.mistakes => tr('Ahora, lo que fallaste'),
    };

String praiseText(ClosingWords w) => switch (w.praise) {
      Praise.right => tr('Dijiste bien {0} de {1}.', [w.right, w.total]),
      Praise.talked => trn(w.turns, 'Hablaste {0} vez con Brainy en inglés.', 'Hablaste {0} veces con Brainy en inglés.'),
      Praise.came => tr('Viniste a hablar inglés. Eso es lo que más cuenta.'),
    };

String tomorrowText(ClosingWords w) => switch (w.tomorrow) {
      Tomorrow.missing when w.what == 'subject' => tr('Mañana, fíjate en decir quién lo hace: «he», «she», «the dog»…'),
      Tomorrow.missing when w.what == 's' => tr('Mañana, fíjate en la «-s»: «he works», «she drinks».'),
      Tomorrow.missing when w.what == 'article' => tr('Mañana, fíjate en decir «a» o «the».'),
      Tomorrow.missing => tr('Mañana, fíjate en decir «{0}».', [const {'ing': '-ing', 'dont': "don't", 'doesnt': "doesn't"}[w.what] ?? w.what]),
      Tomorrow.repeat => tr('Mañana, otra vez: «{0}».', [w.what]),
      Tomorrow.goOn => tr('Mañana seguimos desde aquí.'),
    };
